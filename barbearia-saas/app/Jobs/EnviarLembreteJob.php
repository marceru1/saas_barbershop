<?php

namespace App\Jobs;

use App\Contracts\WhatsAppSender;
use App\Enums\AgendamentoStatus;
use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Models\Agendamento;
use App\Models\Lembrete;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

/**
 * Task 4.2 — envio de um lembrete pela porta WhatsAppSender (D6).
 *
 * Idempotência: só envia enquanto o lembrete NÃO está 'enviado' — despacho
 * duplicado ou retry tardio não reenvia. Falha marca status='erro' +
 * erro_msg na hora (visível p/ o dono) e RELANÇA a exceção para a fila
 * aplicar tries/backoff; na última tentativa o lembrete permanece 'erro'.
 */
final class EnviarLembreteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** Backoff entre tentativas: 1ª re-tentativa +30s, 2ª +120s. */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $lembreteId,
    ) {}

    public function handle(WhatsAppSender $sender): void
    {
        $lembrete = Lembrete::query()
            ->with(['agendamento.cliente', 'agendamento.barbearia'])
            ->find($this->lembreteId);

        if ($lembrete === null) {
            return; // registro removido: fila não tem o que fazer
        }

        if ($lembrete->status === LembreteStatus::Enviado) {
            return; // já enviado: idempotência contra despachos duplicados
        }

        $agendamento = $lembrete->agendamento;

        if ($agendamento === null || $agendamento->cliente === null || $agendamento->barbearia === null) {
            $lembrete->update([
                'status' => LembreteStatus::Erro,
                'erro_msg' => 'Relação agendamento/cliente/barbearia incompleta — sem tentativa de envio.',
            ]);

            return; // falha estrutural: retry não resolve, encerra sem exceção
        }

        // Se o agendamento morreu DEPOIS da geração (cancelamento, no show,
        // conclusão), lembrar o cliente de um horário inexistente só atrapalha.
        if (in_array($agendamento->status, [
            AgendamentoStatus::Cancelado,
            AgendamentoStatus::Concluido,
            AgendamentoStatus::NoShow,
        ], true)) {
            return; // fica 'pendente', sem envio, para auditoria
        }

        try {
            // Telefone já normalizado em E.164 na entrada do agendamento (D4).
            $sender->send($agendamento->cliente->telefone, $this->montarTexto($lembrete->tipo, $agendamento));
        } catch (Throwable $excecao) {
            $lembrete->update([
                'status' => LembreteStatus::Erro,
                'erro_msg' => $excecao->getMessage(),
            ]);

            throw $excecao; // backoff [30, 120]; tentativas excedidas → lembrete fica 'erro'
        }

        $lembrete->update([
            'status' => LembreteStatus::Enviado,
            'enviado_em' => now(),
            'erro_msg' => null,
        ]);
    }

    private function montarTexto(LembreteTipo $tipo, Agendamento $agendamento): string
    {
        $hora = $agendamento->horario_inicio->format('H:i');

        return match ($tipo) {
            LembreteTipo::VinteQuatroHoras => sprintf(
                'Olá, %s! Passando pra lembrar do seu horário ✂️ %s às %s na %s. Confirmado? Responda SIM ou CANCELAR.',
                $agendamento->cliente->nome,
                $agendamento->data->format('d/m/Y'),
                $hora,
                $agendamento->barbearia->nome,
            ),
            LembreteTipo::UmaHora => sprintf(
                'Seu horário é HOJE às %s na %s. Estamos te esperando! ✂️',
                $hora,
                $agendamento->barbearia->nome,
            ),
            default => throw new RuntimeException("Lembrete '{$tipo->value}' não tem template de envio."),
        };
    }
}
