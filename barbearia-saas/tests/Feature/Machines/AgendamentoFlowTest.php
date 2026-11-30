<?php

namespace Tests\Feature\Machines;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use App\Enums\MensagemDirecao;
use App\Enums\MensagemProcessadoPor;
use App\Enums\MensagemTipo;
use App\Exceptions\AgendaIndisponivelException;
use App\Exceptions\DecisionClientException;
use App\Jobs\ProcessarMensagemLLMJob;
use App\Machines\AgendamentoFlow;
use App\Machines\Support\CalendarioGateway;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\BarbeiroHorario;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\Servico;
use App\Services\LLM\DecisionClient;
use App\Services\LLM\DecisionClientFactory;
use App\Services\LLM\FakeDecisionClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

/**
 * Contrato do WhatsAppSender (app/Contracts/WhatsAppSender.php, agent do
 * webhook) ainda pode não existir no momento deste teste (código paralelo).
 * Para validar o fluxo E a injeção pelo construtor sem depender da ordem dos
 * agents, um shim equivalente à assinatura prometida é definido APENAS se o
 * contrato real não estiver presente; quando estiver, o shim é ignorado.
 */
if (! interface_exists(\App\Contracts\WhatsAppSender::class)) {
    eval('namespace App\Contracts; interface WhatsAppSender { public function send(string $phone, string $text): void; }');
}

if (! class_exists('Tests\Feature\Machines\FakeWhatsAppSender', false)) {
    eval('namespace Tests\Feature\Machines; class FakeWhatsAppSender implements \App\Contracts\WhatsAppSender {'
        .' public array $enviados = [];'
        .' public function send(string $phone, string $text): void { $this->enviados[] = [$phone, $text]; }'
        .' }');
}

/**
 * Fluxo E2E da máquina do agendamento com driver "fake": decisões são
 * registradas por pergunta (id => valor) num FakeDecisionClient entregue ao
 * fluxo substituindo o DecisionClientFactory no container. A agenda usa o
 * gateway REAL (fallback interno) com dados próprios (RefreshDatabase).
 */
beforeEach(function () {
    $this->zap = new FakeWhatsAppSender();
    $this->fake = new FakeDecisionClient();

    $this->app->bind(\App\Contracts\WhatsAppSender::class, fn () => $this->zap);
    $this->app->bind(
        DecisionClientFactory::class,
        fn () => new class($this->fake) extends DecisionClientFactory {
            public function __construct(private readonly FakeDecisionClient $fake)
            {
            }

            public function criar(): DecisionClient|FakeDecisionClient
            {
                return $this->fake;
            }
        }
    );

    $this->barbeariaSlug = 'central-test';
    $this->barbearia = Barbearia::factory()->create([
        'slug' => $this->barbeariaSlug,
        'horario_abertura' => '08:00',
        'horario_fechamento' => '19:00',
        'dias_funcionamento' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
        'intervalo_agendamento' => 30,
        'ativa' => true,
    ]);

    $this->corte = Servico::create([
        'barbearia_id' => $this->barbearia->id,
        'nome' => 'Corte de Cabelo', 'preco' => 35, 'duracao_minutos' => 30,
        'categoria' => 'corte', 'ativo' => true,
    ]);
    $this->barba = Servico::create([
        'barbearia_id' => $this->barbearia->id,
        'nome' => 'Barba', 'preco' => 25, 'duracao_minutos' => 20,
        'categoria' => 'barba', 'ativo' => true,
    ]);

    $this->joao = Barbeiro::factory()->create(['barbearia_id' => $this->barbearia->id, 'nome' => 'João']);
    $this->maria = Barbeiro::factory()->create(['barbearia_id' => $this->barbearia->id, 'nome' => 'Maria']);

    // Janelas dos barbeiros (exigidas pela AvailabilityEngine / MontaQuery):
    // mesmas horas da barbearia, mon-sát, ativas.
    foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat'] as $dia) {
        foreach ([$this->joao, $this->maria] as $barbeiro) {
            BarbeiroHorario::create([
                'barbeiro_id' => $barbeiro->id,
                'dia_semana' => $dia,
                'hora_inicio' => '08:00',
                'hora_fim' => '19:00',
                'ativo' => true,
            ]);
        }
    }

    $this->telefone = '5592999990001';
    $this->cliente = Cliente::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'telefone' => $this->telefone,
        'nome' => 'Zé Teste',
    ]);

    $this->conversa = Conversa::create([
        'barbearia_id' => $this->barbearia->id,
        'cliente_id' => $this->cliente->id,
        'status' => ConversaStatus::Ativa,
        'canal' => 'whatsapp',
        'modo' => ConversaModo::Llm,
        'contexto' => null,
    ]);

    // helper: manda 1 mensagem pela máquina e recarrega a conversa
    $this->mandar = function (string $texto): void {
        $mensagem = Mensagem::create([
            'barbearia_id' => $this->barbearia->id,
            'conversa_id' => $this->conversa->id,
            'direcao' => MensagemDirecao::Entrada,
            'conteudo' => $texto,
            'tipo' => MensagemTipo::Texto,
            'processado_por' => null,
        ]);

        app(AgendamentoFlow::class)->processar($mensagem, $this->conversa);
        $this->conversa->refresh();
    };

    // helper: mensagens de SAÍDA da conversa (ordem de criação)
    $this->saidas = function () {
        return Mensagem::query()
            ->where('conversa_id', $this->conversa->id)
            ->where('direcao', MensagemDirecao::Saida->value)
            ->orderBy('id')
            ->get();
    };

    // helper: semeia um agendamento ativo do cliente (consulta/cancelamento)
    $this->agendamentoSeed = function (): Agendamento {
        $agendamento = Agendamento::create([
            'barbearia_id' => $this->barbearia->id,
            'cliente_id' => $this->cliente->id,
            'barbeiro_id' => $this->joao->id,
            'data' => today()->addDays(2)->toDateString(),
            'horario_inicio' => '10:00',
            'horario_fim' => '11:00',
            'status' => AgendamentoStatus::Pendente,
            'origem' => AgendamentoOrigem::Sistema,
        ]);
        $agendamento->servicos()->attach($this->corte->id, ['preco_cobrado' => 35]);

        return $agendamento;
    };
});

it('roda o fluxo feliz completo: intencao → serviço → barbeiro → horario → confirmar → agendamento criado', function () {
    $this->fake->registrar(['intencao' => 'agendar', 'servico' => '1']); // resto: defaults determinísticos

    ($this->mandar)('quero marcar um corte de cabelo');
    expect($this->conversa->contexto['estado'])->toBe('escolher_servico')
        ->and($this->conversa->status)->toBe(ConversaStatus::Ativa);
    $saidas = ($this->saidas)();
    expect($saidas)->toHaveCount(1)
        ->and($saidas[0]->conteudo)->toContain('Boa! Escolhe o serviço:')
        ->and($saidas[0]->conteudo)->toContain('1. Corte de Cabelo (R$ 35,00)');

    ($this->mandar)('o corte mesmo');
    expect($this->conversa->contexto['estado'])->toBe('escolher_barbeiro')
        ->and($this->conversa->contexto['servico_id'])->toBe($this->corte->id);
    $saidas = ($this->saidas)();
    expect($saidas)->toHaveCount(2)
        ->and($saidas[1]->conteudo)->toContain('Top! Com qual barbeiro?')
        ->and($saidas[1]->conteudo)->toContain('1. Qualquer barbeiro')
        ->and($saidas[1]->conteudo)->toContain('2. João');

    ($this->mandar)('tanto faz, qualquer um');
    expect($this->conversa->contexto['estado'])->toBe('escolher_horario');
    $saidas = ($this->saidas)();
    $textoHorarios = $saidas[2]->conteudo;
    expect($textoHorarios)->toContain('Escolhe um horário:');

    ($this->mandar)('o primeiro que puder');
    expect($this->conversa->contexto['estado'])->toBe('confirmar')
        ->and($this->conversa->contexto['slot'])->toHaveKey('inicio');
    expect(($this->saidas)()[3]->conteudo)->toContain('Confirma: Corte de Cabelo');

    ($this->mandar)('bora, fecha');
    $this->conversa->refresh();

    // Agendamento REAL no banco (fallback interno do gateway neste cenário)
    $agendamento = Agendamento::query()->where('cliente_id', $this->cliente->id)->first();
    expect($agendamento->origem)->toBe(AgendamentoOrigem::Whatsapp)
        ->and($agendamento->status)->toBe(AgendamentoStatus::Pendente)
        ->and($agendamento->barbeiro_id)->toBe($this->joao->id) // "qualquer" → primeiro ativo livre
        ->and($agendamento->horario_fim->format('H:i'))->toBe($agendamento->horario_inicio->copy()->addMinutes(30)->format('H:i'))
        ->and($agendamento->servicos->first()->id)->toBe($this->corte->id)
        ->and((float) $agendamento->servicos->first()->pivot->preco_cobrado)->toBe(35.0);

    $hoje = today()->toDateString();
    $limite = today()->addDays(5)->toDateString();
    expect(Carbon::parse($agendamento->data)->between($hoje, $limite))->toBeTrue();

    // Conversa concluída, presa ao agendamento, estado reservado
    expect($this->conversa->status)->toBe(ConversaStatus::Concluida)
        ->and($this->conversa->agendamento_id)->toBe($agendamento->id)
        ->and($this->conversa->contexto['estado'])->toBe('reservado')
        ->and($this->conversa->tentativas_llm)->toBe(0);

    // 5 saidas (uma por turno): processado_por llm, tipo texto
    $saidas = ($this->saidas)();
    expect($saidas)->toHaveCount(5);
    foreach ($saidas as $saida) {
        expect($saida->processado_por)->toBe(MensagemProcessadoPor::Llm)
            ->and($saida->tipo)->toBe(MensagemTipo::Texto)
            ->and($saida->direcao)->toBe(MensagemDirecao::Saida);
    }
    expect($saidas[4]->conteudo)->toContain('Prontinho! Reservado: Corte de Cabelo')
        ->and($saidas[4]->llm_response)->toBe(['estado' => 'confirmar', 'decisao' => ['pergunta' => 'confirmar', 'valor' => true]]);

    // Mapeamento rótulo→entidade: primeiro horário do menu == horário reservado
    preg_match('/(\d{2}:\d{2})/', $textoHorarios, $m);
    expect($m)->not->toBeEmpty()
        ->and($m[1])->toBe($agendamento->horario_inicio->format('H:i'));

    // WhatsAppSender chamado por turno; entradas marcadas com o caminho usado
    expect($this->zap->enviados)->toHaveCount(5)
        ->and($this->zap->enviados[4][0])->toBe($this->telefone);
});

it('mapeia o rótulo 2 da lista para o serviço Barba (clef escolhe POR RÓTULO)', function () {
    $this->fake->registrar(['intencao' => 'agendar', 'servico' => '2', 'barbeiro' => '1']);

    ($this->mandar)('quero barba');
    ($this->mandar)('a barba');

    expect($this->conversa->contexto['servico_id'])->toBe($this->barba->id)
        ->and($this->conversa->contexto['estado'])->toBe('escolher_barbeiro');
});

it('pula a escolha de barbeiro quando só existe 1 barbeiro ativo', function () {
    $this->maria->update(['ativo' => false]);
    $this->fake->registrar(['intencao' => 'agendar', 'servico' => '1']);

    ($this->mandar)('quero cortar');
    ($this->mandar)('corte');

    expect($this->conversa->contexto['estado'])->toBe('escolher_horario')
        ->and($this->conversa->contexto['barbeiro_id'])->toBe($this->joao->id);
});

it('degrada para o modo Menu após 2 falhas seguidas do clef e volta ao fluxo guiado pelo menu', function () {
    $this->app->bind(DecisionClientFactory::class, fn () => new class extends DecisionClientFactory {
        public function criar(): DecisionClient|FakeDecisionClient
        {
            throw new DecisionClientException('resposta malformada (simulação de teste)');
        }
    });

    ($this->mandar)('blá blá blá'); // falha 1: mensagem simpática + re-enunciado
    $this->conversa->refresh();
    expect($this->conversa->tentativas_llm)->toBe(1)
        ->and($this->conversa->modo)->toBe(ConversaModo::Llm)
        ->and(($this->saidas)()->last()->conteudo)->toContain('Vamos tentar de novo');

    ($this->mandar)('xuxu belelele'); // falha 2: menu de dígitos
    $this->conversa->refresh();
    expect($this->conversa->tentativas_llm)->toBe(2)
        ->and($this->conversa->modo)->toBe(ConversaModo::Menu)
        ->and($this->conversa->contexto['estado'])->toBe('menu')
        ->and($this->conversa->status)->toBe(ConversaStatus::Ativa);
    $menu = ($this->saidas)()->last();
    expect($menu->tipo)->toBe(MensagemTipo::Menu)
        ->and($menu->processado_por)->toBe(MensagemProcessadoPor::Menu)
        ->and($menu->conteudo)->toContain('1 - agendar horário')
        ->and($menu->conteudo)->toContain('3 - cancelar horário');

    ($this->mandar)('1'); // opção do menu: agendar -> reativa o fluxo guiado (sem clef)
    $this->conversa->refresh();
    expect($this->conversa->modo)->toBe(ConversaModo::Llm)
        ->and($this->conversa->tentativas_llm)->toBe(0)
        ->and($this->conversa->contexto['estado'])->toBe('escolher_servico')
        ->and(($this->saidas)()->last()->conteudo)->toContain('Boa! Escolhe o serviço:');
});

it('resolve o modo Menu sem clef: listar horários, cancelar por dígitos e humano', function () {
    $this->app->bind(DecisionClientFactory::class, fn () => new class extends DecisionClientFactory {
        public function criar(): DecisionClient|FakeDecisionClient
        {
            throw new DecisionClientException('resposta malformada (simulação de teste)');
        }
    });

    $agendamento = ($this->agendamentoSeed)();

    ($this->mandar)('a');
    ($this->mandar)('b'); // 2 falhas -> menu
    ($this->mandar)('2'); // meus horários (menu)
    $this->conversa->refresh();
    expect($this->conversa->status)->toBe(ConversaStatus::Concluida)
        ->and(($this->saidas)()->last()->conteudo)->toContain('Seus horários:')
        ->and(($this->saidas)()->last()->conteudo)->toContain('Corte de Cabelo');

    // Nova conversa já em modo menu (a anterior concluiu; webhook abriria outra)
    $this->conversa = Conversa::create([
        'barbearia_id' => $this->barbearia->id,
        'cliente_id' => $this->cliente->id,
        'status' => ConversaStatus::Ativa,
        'modo' => ConversaModo::Menu,
        'contexto' => ['estado' => 'menu', 'menu' => null],
    ]);

    ($this->mandar)('3'); // cancelar (menu)
    expect($this->conversa->contexto['menu'])->toBe('cancelar_escolher');

    ($this->mandar)('1'); // escolhe o único agendamento da lista
    expect($this->conversa->contexto['menu'])->toBe('cancelar_confirmar')
        ->and($this->conversa->contexto['agendamento_id'])->toBe($agendamento->id);

    ($this->mandar)('1'); // confirma o cancelamento
    $agendamento->refresh();
    $this->conversa->refresh();
    expect($agendamento->status)->toBe(AgendamentoStatus::Cancelado)
        ->and($agendamento->cancelamento_motivo)->toBe('cancelado pelo cliente via WhatsApp')
        ->and($this->conversa->status)->toBe(ConversaStatus::Concluida)
        ->and(($this->saidas)()->last()->conteudo)->toContain('Horário cancelado');
});

it('cancela pelo fluxo guiado (LLM) confirmando com noul', function () {
    $agendamento = ($this->agendamentoSeed)();
    $this->fake->registrar(['intencao' => 'cancelar', 'cancelar_escolha' => '1', 'cancelar_ok' => true]);

    ($this->mandar)('preciso cancelar meu horário');
    expect($this->conversa->contexto['estado'])->toBe('cancelar_escolher')
        ->and(($this->saidas)()->last()->conteudo)->toContain('Escolhe o horário que quer cancelar:');

    ($this->mandar)('o único');
    expect($this->conversa->contexto['estado'])->toBe('cancelar_confirmar')
        ->and(($this->saidas)()->last()->conteudo)->toContain('Cancela Corte de Cabelo');

    ($this->mandar)('cancela sim');
    $agendamento->refresh();
    expect($agendamento->status)->toBe(AgendamentoStatus::Cancelado)
        ->and($agendamento->cancelamento_motivo)->toBe('cancelado pelo cliente via WhatsApp')
        ->and($this->conversa->status)->toBe(ConversaStatus::Concluida)
        ->and(($this->saidas)()->last()->conteudo)->toContain('Feito! Horário cancelado');
});

it('lista os horários ativos do telefone na consulta', function () {
    ($this->agendamentoSeed)();
    $this->fake->registrar(['intencao' => 'consultar']);

    ($this->mandar)('quero ver meus horários');

    $conteudo = ($this->saidas)()->last()->conteudo;
    $data = today()->addDays(2)->format('d/m');
    expect($conteudo)->toContain('Seus horários:')
        ->toContain('Corte de Cabelo')
        ->toContain($data)
        ->toContain('10:00')
        ->and($this->conversa->status)->toBe(ConversaStatus::Concluida)
        ->and($this->conversa->contexto['estado'])->toBe('consultar');
});

it('devolve simpátia e volta um estado quando o slot recusa na reserva', function () {
    $this->fake->registrar(['intencao' => 'agendar', 'servico' => '1', 'barbeiro' => '1', 'horario' => '1']);

    ($this->mandar)('quero cortar');
    ($this->mandar)('corte');
    ($this->mandar)('qualquer');
    ($this->mandar)('o primeiro');
    expect($this->conversa->contexto['estado'])->toBe('confirmar');

    // Gateway que recusa a reserva no exato momento da confirmação
    $this->app->instance(CalendarioGateway::class, new class extends CalendarioGateway {
        public function criarAgendamento(
            Barbearia $barbearia,
            Cliente $cliente,
            ?Barbeiro $barbeiro,
            string $data,
            string $inicio,
            string $fim,
            array $servicoIds,
            AgendamentoOrigem $origem,
        ): Agendamento {
            throw new AgendaIndisponivelException('slot ocupado (test stub)');
        }
    });

    ($this->mandar)('bora fechar');
    $this->conversa->refresh();

    expect(Agendamento::query()->where('cliente_id', $this->cliente->id)->count())->toBe(0)
        ->and($this->conversa->status)->toBe(ConversaStatus::Ativa)
        ->and($this->conversa->contexto['estado'])->toBe('escolher_barbeiro') // estado anterior
        ->and(($this->saidas)()->last()->conteudo)->toContain('Essa hora acabou de ser ocupada')
        ->and(($this->saidas)()->last()->conteudo)->toContain('Com qual barbeiro?');
});

it('processa pelo job e não reprocessa mensagem já marcada (idempotência)', function () {
    $this->fake->registrar(['intencao' => 'agendar', 'servico' => '1', 'barbeiro' => '1', 'horario' => '1']);

    ProcessarMensagemLLMJob::dispatch(99999999, $this->conversa->id); // ids inexistentes: ignora
    expect(Agendamento::query()->count())->toBe(0)
        ->and(($this->saidas)())->toHaveCount(0);

    ($this->mandar)('quero cortar');
    ($this->mandar)('corte');
    ($this->mandar)('qualquer');
    ($this->mandar)('o primeiro');
    ($this->mandar)('sim, fechar');

    $saidas = ($this->saidas)();
    expect($saidas)->toHaveCount(5)
        ->and(Agendamento::query()->where('cliente_id', $this->cliente->id)->count())->toBe(1);

    // Redesparche da mensagem já processada: NADA novo é gerado
    $ultimaEntrada = Mensagem::query()
        ->where('conversa_id', $this->conversa->id)
        ->where('direcao', MensagemDirecao::Entrada->value)
        ->orderByDesc('id')
        ->first();
    expect($ultimaEntrada->processado_por)->toBe(MensagemProcessadoPor::Llm);

    ProcessarMensagemLLMJob::dispatch($ultimaEntrada->id, $this->conversa->id);
    expect(($this->saidas)())->toHaveCount(5)
        ->and(Agendamento::query()->where('cliente_id', $this->cliente->id)->count())->toBe(1);
});

it('simulador barbearia:simular-zap conduz a conversa até a reserva no console', function () {
    $argsBase = ['--telefone' => $this->telefone, '--slug' => $this->barbeariaSlug];

    Artisan::call('barbearia:simular-zap', ['texto' => 'oi, quero agendar'] + $argsBase); // → prompt serviço
    expect(Artisan::output())->toContain('Boa! Escolhe o serviço');

    Artisan::call('barbearia:simular-zap', ['texto' => 'o corte'] + $argsBase); // → prompt barbeiro
    expect(Artisan::output())->toContain('Com qual barbeiro');

    Artisan::call('barbearia:simular-zap', ['texto' => 'qualquer'] + $argsBase); // → prompt horário
    expect(Artisan::output())->toContain('Escolhe um horário');

    Artisan::call('barbearia:simular-zap', ['texto' => 'o primeiro'] + $argsBase); // → confirmação
    expect(Artisan::output())->toContain('Confirma:');

    Artisan::call('barbearia:simular-zap', ['texto' => 'sim, fechar'] + $argsBase); // → reservado
    $saida = Artisan::output();
    expect($saida)->toContain('Prontinho! Reservado')
        ->toContain('[BOT →');

    $agendamento = Agendamento::query()->where('cliente_id', $this->cliente->id)->first();
    $servico = $agendamento->servicos->first()->id;
    expect($agendamento->origem)->toBe(AgendamentoOrigem::Whatsapp)
        ->and($servico)->toBe($this->corte->id);

    $conversa = $this->cliente->conversas()->orderBy('id')->first();
    expect($conversa->status)->toBe(ConversaStatus::Concluida)
        ->and($conversa->agendamento_id)->toBe($agendamento->id);
});

// ── Estado identificar (perguntar o nome no 1º contato) ────────────────────

it('pergunta o nome no 1º contato, salva no cliente e segue para a intenção', function () {
    $this->cliente->update(['nome' => 'Cliente']); // genérico, como o webhook cria sem pushName
    $this->conversa->update(['contexto' => ['estado' => 'identificar']]);

    // 1ª mensagem não é só um nome: bot saúda e pergunta o nome
    $this->fake->registrar(['nome' => false]);
    ($this->mandar)('oi, quero cortar hoje');
    expect($this->conversa->contexto['estado'])->toBe('identificar')
        ->and($this->conversa->contexto['tentativas_nome'])->toBe(1)
        ->and(($this->saidas)()->last()->conteudo)->toContain('Como posso te chamar?')
        ->and($this->cliente->nome)->toBe('Cliente'); // ainda não sobrescreveu

    // O nome chega: salva no cliente e oferece a intenção
    $this->fake->registrar(['nome' => true, 'intencao' => 'agendar']);
    ($this->mandar)('Marcelo');
    $this->cliente->refresh();
    expect($this->cliente->nome)->toBe('Marcelo')
        ->and($this->conversa->contexto['estado'])->toBe('intencao')
        ->and($this->conversa->contexto['tentativas_nome'])->toBe(0)
        ->and(($this->saidas)()->last()->conteudo)->toContain('Prazer, Marcelo!')
        ->and(($this->saidas)()->last()->conteudo)->toContain('agendar um horário');

    // A intenção flui normalmente em seguida
    ($this->mandar)('quero cortar hoje');
    expect($this->conversa->contexto['estado'])->toBe('escolher_servico');
});

it('não trava o agendamento: 2 falhas no nome seguem para a intenção sem sobrescrever', function () {
    $this->cliente->update(['nome' => 'Zé Zap']); // pushName qualquer já salvo
    $this->conversa->update(['contexto' => ['estado' => 'identificar']]);

    $this->fake->registrar(['nome' => false, 'intencao' => 'agendar']);
    ($this->mandar)('oi');                    // 1ª falha: pergunta o nome
    ($this->mandar)('quero cortar');          // 2ª falha: desiste do nome

    expect($this->conversa->contexto['estado'])->toBe('intencao')
        ->and($this->conversa->contexto['tentativas_nome'])->toBe(0)
        ->and($this->cliente->nome)->toBe('Zé Zap') // pushName preservado
        ->and(($this->saidas)()->last()->conteudo)->toContain('Sem problema!');

    // O fluxo de agendamento segue normal a partir da intenção
    ($this->mandar)('quero cortar hoje');
    expect($this->conversa->contexto['estado'])->toBe('escolher_servico');
});
