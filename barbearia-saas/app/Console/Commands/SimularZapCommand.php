<?php

namespace App\Console\Commands;

use App\Contracts\WhatsAppSender;
use App\Jobs\ProcessarMensagemLLMJob;
use App\Machines\AgendamentoFlow;
use App\Models\Barbearia;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Enums\MensagemDirecao;
use App\Enums\MensagemTipo;
use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;

/**
 * Banco de teste E2E real do bot: simula um WhatsApp no console, chamando a
 * máquina SINCRONAMENTE (--sync=true, default) ou enfileirando o job.
 *
 *   php artisan barbearia:simular-zap "quero cortar" \
 *       --telefone=5592999990001 --slug=barberflow
 *
 * Sobre o WhatsAppSender: o BINDING OFICIAL da interface é do agent do
 * webhook. Aqui (simulador) o sender SEMPRE é sobrescrito por um eco que
 * imprime no console — assim o simular nunca dispara mensagem real para
 * clientes. O mesmo vale se o contrato ainda não existir: um shim com a
 * MESMA assinatura (send(string $phone, string $text): void) é avaliado
 * apenas nesse caso (e é ignorado quando o contrato real do outro agent
 * estiver disponível).
 */
final class SimularZapCommand extends Command
{
    protected $signature = 'barbearia:simular-zap
        {texto : Mensagem escrita pelo cliente}
        {--telefone=5592999990001 : Telefone do cliente (único por barbearia)}
        {--slug= : Slug da barbearia (default: primeira ativa)}
        {--sync= : Processar sem fila (default true; false enfileira o job)}';

    protected $description = 'Simula uma mensagem de WhatsApp entrando no bot (máquina do agendamento)';

    /** @var list<array{0: string, 1: string}> */
    private array $enviados = [];

    /** Registro do eco do bot (chamado pelo sender anônimo do binding). */
    public function registrarEnvio(string $phone, string $text): void
    {
        $this->enviados[] = [$phone, $text];
    }

    public function handle(): int
    {
        $this->garantirContratoWhatsApp($this->getLaravel());

        $barbearia = $this->resolverBarbearia();
        if ($barbearia === null) {
            $this->error('Nenhuma barbearia encontrada (ativa) para simular.');

            return self::FAILURE;
        }

        $telefone = (string) $this->option('telefone');
        $cliente = Cliente::query()->firstOrCreate(
            ['barbearia_id' => $barbearia->id, 'telefone' => $telefone],
            ['nome' => 'Cliente WhatsApp'],
        );

        $conversa = $cliente->conversaAtiva() ?? Conversa::create([
            'barbearia_id' => $barbearia->id,
            'cliente_id' => $cliente->id,
            'status' => 'ativa',
            'canal' => 'whatsapp',
            'modo' => 'llm',
            // Cliente novo/nome genérico: o bot pergunta o nome antes da
            // intenção (mesma regra do webhook real).
            'contexto' => $cliente->wasRecentlyCreated || self::nomeGenerico($cliente->nome)
                ? ['estado' => 'identificar']
                : null,
        ]);

        $mensagem = Mensagem::create([
            'barbearia_id' => $barbearia->id,
            'conversa_id' => $conversa->id,
            'direcao' => MensagemDirecao::Entrada,
            'conteudo' => (string) $this->argument('texto'),
            'tipo' => MensagemTipo::Texto,
            'processado_por' => null, // a máquina marca no fim do turno
        ]);

        $this->line("[CLIENTE {$telefone}] ".$this->argument('texto'));

        if ($this->sincrono()) {
            app(AgendamentoFlow::class)->processar($mensagem, $conversa);
            foreach ($this->enviados as [$telefone1, $texto1]) {
                $this->line("[BOT → {$telefone1}] ".$texto1);
            }
            $this->line('[conversa: '.$conversa->status->label().' | modo '.$conversa->modo->label().
                ' | estado '.($conversa->contexto['estado'] ?? '(nulo)').
                ' | tentativas_llm '.$conversa->tentativas_llm.']');

            return self::SUCCESS;
        }

        ProcessarMensagemLLMJob::dispatch($mensagem->id, $conversa->id);
        $this->line("[BOT] job enfileirado: ProcessarMensagemLLMJob(mensagem={$mensagem->id}, conversa={$conversa->id}) — rode um queue worker para ver a resposta.");

        return self::SUCCESS;
    }

    private function sincrono(): bool
    {
        // Flag --sync default true; qualquer valor diferente de false/0/no mantém sync.
        $valor = $this->option('sync');
        if ($valor === null || $valor === '') {
            return true;
        }

        return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
    }

    private function resolverBarbearia(): ?Barbearia
    {
        $slug = (string) $this->option('slug');

        if ($slug !== '') {
            return Barbearia::query()->where('slug', $slug)->first();
        }

        return Barbearia::query()->where('ativa', true)->orderBy('id')->first();
    }

    /** Nome que não serve para tratamento (fallback do pushName vazio). */
    private static function nomeGenerico(string $nome): bool
    {
        $nome = trim($nome);

        return $nome === '' || mb_strtolower($nome) === 'cliente';
    }

    /**
     * Simulador nunca envia WhatsApp real: sobrescreve o binding com um eco.
     * E, se o contrato do agent do webhook ainda não existir (arquivo
     * app/Contracts/WhatsAppSender.php em criação paralela), define um shim
     * equivalente à assinatura prometida — só nesse caso.
     */
    private function garantirContratoWhatsApp(Application $app): void
    {
        if (! interface_exists(WhatsAppSender::class)) {
            eval('namespace App\Contracts; interface WhatsAppSender { public function send(string $phone, string $text): void; }');
        }

        $app->bind(WhatsAppSender::class, function () {
            $comando = $this;

            return new class($comando) implements WhatsAppSender {
                public function __construct(private readonly SimularZapCommand $comando)
                {
                }

                public function send(string $phone, string $text): void
                {
                    $this->comando->registrarEnvio($phone, $text);
                }
            };
        });
    }
}
