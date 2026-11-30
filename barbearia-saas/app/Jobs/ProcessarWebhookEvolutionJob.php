<?php

namespace App\Jobs;

use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use App\Enums\MensagemDirecao;
use App\Machines\EstadoFluxo;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\ValueObjects\EvolutionWebhookPayload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Processa uma mensagem de webhook da Evolution fora do ciclo HTTP.
 *
 * Idempotente por `mensagens.whatsapp_msg_id`: repetições da Evolution
 * geram no máximo 1 Mensagem. Ainda NÃO responde — o gancho do bot
 * (LLM/menu) está marcado no fim do handle().
 */
final class ProcessarWebhookEvolutionJob implements ShouldQueue
{
    // Queueable = Dispatchable + InteractsWithQueue + Bus\Queueable + SerializesModels
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $barbeariaId,
        public readonly EvolutionWebhookPayload $payload,
    ) {}

    public function handle(): void
    {
        $payload = $this->payload;

        // Só mensagens novas do cliente, com texto, e não em grupo.
        if (! $payload->isFromUser() || ! $payload->hasText()) {
            return;
        }

        // Idempotência: o mesmo push do WhatsApp pode chegar mais de uma vez.
        $jaGravada = Mensagem::query()
            ->where('whatsapp_msg_id', $payload->msgId)
            ->exists();

        if ($jaGravada) {
            return;
        }

        $cliente = $this->resolveCliente($payload)
            ?? $this->criaCliente($payload);

        $conversa = $cliente->conversaAtiva()
            ?? $this->criaConversa($cliente);

        $mensagem = $this->gravaMensagem($conversa, $payload);

        // ── GANCHO DO BOT (plugar definitivo): ──
        // Mensagem gravada com processado_por NULL; a máquina
        // (AgendamentoFlow) decide o turno e marca (llm|menu) ao fim.
        // $tries=1 no job do bot: falha de HTTP/parse do clef não é erro
        // de fila — a máquina degrada ao menu via tentativas_llm.
        ProcessarMensagemLLMJob::dispatch($mensagem->id, $conversa->id);
    }

    /**
     * Cliente por telefone dentro da barbearia do webhook.
     * (Em jobs não há sessão; o global scope do trait é inativo aqui.)
     */
    private function resolveCliente(EvolutionWebhookPayload $payload): ?Cliente
    {
        /** @var Cliente|null $cliente */
        $cliente = Cliente::query()
            ->where('barbearia_id', $this->barbeariaId)
            ->where('telefone', $payload->senderPhone())
            ->first();

        return $cliente;
    }

    private function criaCliente(EvolutionWebhookPayload $payload): Cliente
    {
        return Cliente::query()->create([
            'barbearia_id' => $this->barbeariaId,
            'nome'         => $payload->pushName !== '' ? $payload->pushName : 'Cliente',
            'telefone'     => $payload->senderPhone(),
        ]);
    }

    /**
     * Primeiro contato: conversa nova (o bot responde por ela a partir daqui).
     * Cliente recém-criado (ou com nome genérico no banco) começa em
     * `identificar` — o bot pergunta o nome antes de seguir para a intenção.
     */
    private function criaConversa(Cliente $cliente): Conversa
    {
        $contexto = $cliente->wasRecentlyCreated || self::nomeGenerico($cliente->nome)
            ? ['estado' => EstadoFluxo::Identificar->value]
            : null;

        return Conversa::query()->create([
            'barbearia_id' => $this->barbeariaId,
            'cliente_id'   => $cliente->id,
            'status'       => ConversaStatus::Ativa,
            'canal'        => 'whatsapp',
            'modo'         => ConversaModo::Llm,
            'contexto'     => $contexto,
        ]);
    }

    /** Nome que não serve para tratamento (fallback "Cliente" do pushName vazio). */
    private static function nomeGenerico(string $nome): bool
    {
        $nome = trim($nome);

        return $nome === '' || mb_strtolower($nome) === 'cliente';
    }

    /**
     * Grava a entrada. `firstOrCreate` por whatsapp_msg_id cobre a corrida
     * benigna entre dois workers (sem unique index na coluna hoje); em
     * sqlite/memory-testes é determinístico.
     */
    private function gravaMensagem(Conversa $conversa, EvolutionWebhookPayload $payload): Mensagem
    {
        return Mensagem::query()->firstOrCreate([
            'whatsapp_msg_id' => $payload->msgId,
        ], [
            'barbearia_id'   => $this->barbeariaId,
            'conversa_id'    => $conversa->id,
            'direcao'        => MensagemDirecao::Entrada,
            'conteudo'       => $payload->text,
            'tipo'           => $payload->tipo,
            'processado_por' => null, // definido pelo bot quando responder
            'created_at'     => $payload->messageTimestamp !== null
                ? Carbon::createFromTimestamp($payload->messageTimestamp)
                : now(),
        ]);
    }
}
