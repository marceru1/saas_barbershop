<?php

use App\Contracts\EvolutionInstanceResolver;
use App\Contracts\WhatsAppSender;
use App\Enums\DiaSemana;
use App\Evolution\EvolutionConnector;
use App\Evolution\Requests\SendTextRequest;
use App\Jobs\ProcessarWebhookEvolutionJob;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\BarbeiroHorario;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\Servico;
use App\Enums\MensagemDirecao;
use App\Enums\MensagemTipo;
use App\Services\LLM\DecisionClient;
use App\Services\LLM\DecisionClientFactory;
use App\Services\LLM\FakeDecisionClient;
use App\Services\WhatsApp\BarbeariaInstanceResolver;
use App\Services\WhatsApp\EvolutionSender;
use App\Services\WhatsApp\LogSender;
use App\ValueObjects\EvolutionInstance;
use App\ValueObjects\EvolutionWebhookPayload;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Response;

/** Payload do fixture Evolution, com mutação opcional para variações de teste. */
function fixtureEvolution(?callable $mutate = null): array
{
    $payload = json_decode(
        File::get(base_path('tests/Fixtures/evolution/messages-upsert.json')),
        true,
    );

    if ($mutate !== null) {
        $mutate($payload);
    }

    return $payload;
}

beforeEach(function () {
    config()->set('whatsapp.sender', 'log');

    // Bot de decisões: fake. O 1º contato agora começa no estado
    // `identificar` (cliente novo); a mensagem do fixture ("Oi! Você tem
    // horário hoje à tarde?") NÃO é só um nome — o bot responde perguntando
    // como chamar o cliente.
    $this->fake = new FakeDecisionClient();
    $this->fake->registrar(['nome' => false]);
    $this->app->bind(DecisionClientFactory::class, fn () => new class($this->fake) extends DecisionClientFactory {
        public function __construct(private readonly FakeDecisionClient $fake)
        {
        }

        public function criar(): DecisionClient|FakeDecisionClient
        {
            return $this->fake;
        }
    });

    $this->barbearia = Barbearia::factory()->create([
        'evolution_instance_id'  => 'barbearia-9f2a',
        'evolution_instance_key' => 'chave-webhook-secreta',
    ]);

    // Catálogo mínimo p/ o bot manter a conversa ATIVA entre os pushes
    // (ele agora responde; sem serviço ele concluiria a conversa na hora).
    $this->servico = Servico::create([
        'barbearia_id'    => $this->barbearia->id,
        'nome'            => 'Corte Masculino',
        'preco'           => 35.00,
        'duracao_minutos' => 30,
        'categoria'       => 'Corte',
        'ativo'           => true,
    ]);
    $barbeiro = Barbeiro::factory()->create(['barbearia_id' => $this->barbearia->id]);
    foreach (DiaSemana::cases() as $dia) {
        BarbeiroHorario::create([
            'barbeiro_id' => $barbeiro->id,
            'dia_semana'  => $dia,
            'hora_inicio' => '09:00',
            'hora_fim'    => '18:00',
            'ativo'       => true,
        ]);
    }

    $this->webhookUrl = '/api/v1/webhooks/evolution/barbearia-9f2a';
    $this->apikey     = 'chave-webhook-secreta';
    $this->msgId      = '3EB0B430C6F5D3A6CCB1F2E4';
    $this->phone      = '5592991234567';
});

// ── Endpoints ────────────────────────────────────────────────────────────

it('ping responde pong', function () {
    $this->getJson('/api/v1/ping')->assertOk()->assertJson(['pong' => true]);
});

it('retorna 404 quando a instância não existe', function () {
    $this->postJson('/api/v1/webhooks/evolution/instancia-inexistente', fixtureEvolution())
        ->assertNotFound();
});

it('retorna 401 quando a apikey não bate', function () {
    $this->postJson($this->webhookUrl, fixtureEvolution(), ['apikey' => 'errada'])
        ->assertUnauthorized();

    expect(Mensagem::count())->toBe(0);
});

it('retorna 401 quando a apikey não vem no header', function () {
    $this->postJson($this->webhookUrl, fixtureEvolution())->assertUnauthorized();
});

it('retorna 200 e enfileira o job com apikey correta', function () {
    Queue::fake();

    $this->postJson($this->webhookUrl, fixtureEvolution(), ['apikey' => $this->apikey])
        ->assertOk()
        ->assertJson(['received' => true]);

    Queue::assertPushed(ProcessarWebhookEvolutionJob::class, function (ProcessarWebhookEvolutionJob $job) {
        return $job->barbeariaId === $this->barbearia->id
            && $job->payload->msgId === $this->msgId
            && $job->payload->senderPhone() === $this->phone;
    });
});

it('faz ack 200 sem fila para eventos que não são messages.upsert', function () {
    Queue::fake();

    $this->postJson($this->webhookUrl, fixtureEvolution(
        fn (&$p) => $p['event'] = 'messages.update',
    ), ['apikey' => $this->apikey])->assertOk();

    Queue::assertNothingPushed();
});

// ── Job idempotente + primeiro contato ───────────────────────────────────

it('no primeiro contato cria Cliente + Conversa + Mensagem de entrada', function () {
    $this->postJson($this->webhookUrl, fixtureEvolution(), ['apikey' => $this->apikey])->assertOk();

    $cliente = Cliente::query()->where('telefone', $this->phone)->first();
    expect($cliente)->not->toBeNull()
        ->and($cliente->barbearia_id)->toBe($this->barbearia->id)
        ->and($cliente->nome)->toBe('Marcelo'); // pushName do fixture

    $conversa = Conversa::query()->sole();
    expect($conversa->cliente_id)->toBe($cliente->id)
        ->and($conversa->barbearia_id)->toBe($this->barbearia->id)
        ->and($conversa->status->value)->toBe('ativa')
        ->and($conversa->canal)->toBe('whatsapp')
        // Cliente novo: conversa começa pedindo o nome (estado identificar)
        ->and($conversa->contexto['estado'])->toBe('identificar')
        ->and($conversa->contexto['tentativas_nome'])->toBe(1);

    $mensagem = Mensagem::query()
        ->where('direcao', MensagemDirecao::Entrada)
        ->sole();
    expect($mensagem->conversa_id)->toBe($conversa->id)
        ->and($mensagem->whatsapp_msg_id)->toBe($this->msgId)
        ->and($mensagem->direcao)->toBe(MensagemDirecao::Entrada)
        ->and($mensagem->tipo)->toBe(MensagemTipo::Texto)
        ->and($mensagem->conteudo)->toBe('Oi! Você tem horário hoje à tarde?');

    // O bot (driver fake) responde na hora perguntando o nome do cliente.
    $saida = Mensagem::query()
        ->where('direcao', MensagemDirecao::Saida)
        ->where('conversa_id', $conversa->id)
        ->sole();
    expect($saida->conteudo)->toContain('Como posso te chamar?');
});

it('dedupe: três pushes do mesmo whatsapp_msg_id geram 1 Mensagem', function () {
    $payload = fixtureEvolution();

    foreach (range(1, 3) as $_) {
        $this->postJson($this->webhookUrl, $payload, ['apikey' => $this->apikey])->assertOk();
    }

    // Idempotência do webhook: exatamente 1 ENTRADA para o mesmo msg id.
    // Saídas do bot (driver fake) podem existir, mas não duplicam a entrada.
    expect(Mensagem::query()->where('whatsapp_msg_id', $this->msgId)->count())->toBe(1)
        ->and(Conversa::count())->toBe(1)
        ->and(Cliente::count())->toBe(1);
});

it('segunda mensagem entra na mesma conversa ativa', function () {
    $this->postJson($this->webhookUrl, fixtureEvolution(), ['apikey' => $this->apikey])->assertOk();

    $this->postJson($this->webhookUrl, fixtureEvolution(function (&$p) {
        $p['data']['key']['id'] = 'NOVO-ID-B';
        $p['data']['message']['conversation'] = 'Quero agendar para sexta';
    }), ['apikey' => $this->apikey])->assertOk();

    // Conversa ainda ativa (bot mid-flow, driver fake) -> reutilizada.
    expect(Conversa::count())->toBe(1)
        ->and(Mensagem::query()->where('direcao', MensagemDirecao::Entrada)->count())->toBe(2)
        ->and(Mensagem::query()->where('direcao', MensagemDirecao::Entrada)->latest('id')->first()?->conteudo)
        ->toBe('Quero agendar para sexta');
});

it('não grava mensagem fromMe (eco do próprio bot)', function () {
    $this->postJson($this->webhookUrl, fixtureEvolution(
        fn (&$p) => $p['data']['key']['fromMe'] = true,
    ), ['apikey' => $this->apikey])->assertOk();

    expect(Mensagem::count())->toBe(0)
        ->and(Conversa::count())->toBe(0);
});

it('não atende grupos (@g.us)', function () {
    $this->postJson($this->webhookUrl, fixtureEvolution(function (&$p) {
        $p['data']['key']['remoteJid'] = '120363020000000@g.us';
        $p['data']['key']['participant'] = '5592991234567@s.whatsapp.net';
    }), ['apikey' => $this->apikey])->assertOk();

    expect(Mensagem::count())->toBe(0)
        ->and(Cliente::count())->toBe(0);
});

// ── Drivers de envio ─────────────────────────────────────────────────────

it('LogSender grava notice no canal default', function () {
    Log::spy();

    app(LogSender::class)->send($this->phone, 'Seu horário está confirmado');

    Log::shouldHaveReceived('notice')
        ->with(
            Mockery::on(fn (string $mensagem) => str_contains($mensagem, $this->phone)
                && str_contains($mensagem, 'Seu horário está confirmado')),
            Mockery::on(fn (array $contexto) => ($contexto['phone'] ?? null) === $this->phone),
        )
        ->once();
});

it('resolve o driver em config: log como default e mock substituível no container', function () {
    expect(config('whatsapp.sender'))->toBe('log')
        ->and(app(WhatsAppSender::class))->toBeInstanceOf(LogSender::class);

    $this->mock(WhatsAppSender::class, function ($mock) {
        $mock->shouldReceive('send')->once()->with($this->phone, 'olá do bot');
    });

    app(WhatsAppSender::class)->send($this->phone, 'olá do bot');
});

it('BarbeariaInstanceResolver resolve credenciais da barbearia do cliente', function () {
    Cliente::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'telefone'     => $this->phone,
    ]);

    $instancia = app(BarbeariaInstanceResolver::class)->resolve($this->phone);

    expect($instancia)->toBeInstanceOf(EvolutionInstance::class)
        ->and($instancia->instanceId)->toBe('barbearia-9f2a')
        ->and($instancia->apiKey)->toBe('chave-webhook-secreta');

    expect(fn () => app(BarbeariaInstanceResolver::class)->resolve('5500000000000'))
        ->toThrow(RuntimeException::class);
});

it('EvolutionSender envia sendText com payload e apikey corretos (MockClient)', function () {
    $mockClient = new MockClient([
        SendTextRequest::class => MockResponse::make([
            'messageId' => '3EB0C7BBAA2E1B0D0A0F2A11',
            'status'    => 'PENDING',
        ], 200),
    ]);

    $connector = new EvolutionConnector('http://evolution.test');
    $connector->withMockClient($mockClient);

    $resolver = new class($this->barbearia) implements EvolutionInstanceResolver
    {
        public function __construct(private readonly Barbearia $barbearia) {}

        public function resolve(string $phone): EvolutionInstance
        {
            return new EvolutionInstance(
                (string) $this->barbearia->evolution_instance_id,
                (string) $this->barbearia->evolution_instance_key,
            );
        }
    };

    $sender = new EvolutionSender($resolver, $connector);
    $sender->send($this->phone, 'Seu horário foi confirmado para as 15h');

    $mockClient->assertSent(function (SendTextRequest $request, Response $response) {
        return $request->payload() === [
                'number' => $this->phone,
                'text'   => 'Seu horário foi confirmado para as 15h',
            ]
            && $request->headers()->get('apikey') === 'chave-webhook-secreta'
            && $request->resolveEndpoint() === '/message/sendText/barbearia-9f2a'
            && $response->json('status') === 'PENDING';
    });
});

it('value object parseia fixture e devolve null para payloads estranhos', function () {
    $vo = EvolutionWebhookPayload::fromArray(fixtureEvolution());

    expect($vo->msgId)->toBe($this->msgId)
        ->and($vo->senderPhone())->toBe($this->phone)
        ->and($vo->text)->toBe('Oi! Você tem horário hoje à tarde?')
        ->and($vo->isFromUser())->toBeTrue()
        ->and($vo->instanceName)->toBe('barbearia-9f2a');

    expect(EvolutionWebhookPayload::fromArray(['event' => 'messages.update']))->toBeNull()
        ->and(EvolutionWebhookPayload::fromArray(null))->toBeNull()
        ->and(EvolutionWebhookPayload::fromArray([
            'event' => 'messages.upsert',
            'data'  => ['key' => ['id' => '', 'remoteJid' => '']],
        ]))->toBeNull();
});
