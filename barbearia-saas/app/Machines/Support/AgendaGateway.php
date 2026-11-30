<?php

namespace App\Machines\Support;

use App\Enums\AgendamentoOrigem;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;

/**
 * Seam de agenda entre a máquina do WhatsApp e o núcleo de disponibilidade
 * (app/Scheduling/AvailabilityEngine + app/Actions/Agendamento/*, criados por
 * outro agent). A assinatura segue o contrato combinado:
 *
 * - ConsultarDisponibilidadeAction::executar(Barbearia, ?Barbeiro, string $data
 *   'Y-m-d', array $serviceIds) => lista [{inicio 'H:i', fim 'H:i', barbeiroId}]
 * - CriarAgendamentoAction::executar([...]) com SlotIndisponivelException.
 *
 * A implementação de produção (CalendarioGateway) resolve essas classes pelo
 * container QUANDO existirem e usa um agendador simples interno como fallback
 * enquanto não existem — nenhum arquivo de outro agent é editado daqui.
 */
interface AgendaGateway
{
    /**
     * Slots livres do dia (formato fixo: chaves 'inicio', 'fim', 'barbeiro_id').
     *
     * @param  list<int>  $servicoIds
     * @return list<array{inicio: string, fim: string, barbeiro_id: int|null}>
     */
    public function consultarSlots(Barbearia $barbearia, ?Barbeiro $barbeiro, string $data, array $servicoIds): array;

    /**
     * Persiste o agendamento. Lança \App\Exceptions\SlotIndisponivelException
     * (ou outra falha de domínio) quando o slot vencer/conflitar.
     *
     * @param  list<int>  $servicoIds
     */
    public function criarAgendamento(
        Barbearia $barbearia,
        Cliente $cliente,
        ?Barbeiro $barbeiro,
        string $data,
        string $inicio,
        string $fim,
        array $servicoIds,
        AgendamentoOrigem $origem,
    ): Agendamento;
}
