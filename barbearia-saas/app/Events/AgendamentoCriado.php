<?php

namespace App\Events;

use App\Models\Agendamento;

/**
 * Disparado ao final de CriarAgendamentoAction, depois do commit da transação.
 *
 * Sem listener por enquanto — pontos futuros (Tasks 4.1/4.2 do plan.md):
 * gerar lembretes 24h/1h, notificar o bot/frontend.
 */
final class AgendamentoCriado
{
    public function __construct(public readonly Agendamento $agendamento) {}
}
