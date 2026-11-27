<?php

namespace App\Jobs;

use App\Enums\MensagemDirecao;
use App\Machines\AgendamentoFlow;
use App\Models\Conversa;
use App\Models\Mensagem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * PONTO DE ENCAIXE DO WEBHOOK (outro agent):
 *
 *   // depois de salvar Conversa + Mensagem de entrada (processado_por NULL):
 *   ProcessarMensagemLLMJob::dispatch($mensagem->id, $conversa->id);
 *
 * Invariantes que o webhook DEVE respeitar:
 *  1. A Conversa já existe (ou é criada sem estado: contexto NULL -> máquina
 *     assume intencao; status ativa; modo llm).
 *  2. A Mensagem de entrada é gravada com `processado_por = NULL` — é a
 *     máquina que marca (llm|menu) no fim do turno, e o guard abaixo usa
 *     isso para idempotência (retries/redesparches não processam duas vezes).
 *
 * $tries = 1 de propósito: falha de parse/HTTP do clef NÃO é erro de fila —
 * a própria máquina conta tentativas_llm e degrada para o menu.
 */
final class ProcessarMensagemLLMJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $mensagemId,
        public readonly int $conversaId,
    ) {
    }

    public function handle(): void
    {
        $mensagem = Mensagem::query()->find($this->mensagemId);
        $conversa = Conversa::query()->find($this->conversaId);

        if ($mensagem === null || $conversa === null) {
            return;
        }

        if ($mensagem->direcao !== MensagemDirecao::Entrada) {
            return; // só mensagens recebidas são processadas
        }

        if ($mensagem->processado_por !== null) {
            return; // já processada (idempotência p/ retry/redispatch)
        }

        app(AgendamentoFlow::class)->processar($mensagem, $conversa);
    }
}
