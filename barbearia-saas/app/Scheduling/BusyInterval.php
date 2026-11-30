<?php

namespace App\Scheduling;

use DateTimeImmutable;

/**
 * Intervalo ocupado do dia (agendamento ativo: pendente/confirmado/em_andamento).
 */
final class BusyInterval
{
    /**
     * @param  int|null  $barbeiroId  Barbeiro ocupado. null bloqueia todos os barbeiros
     *                                (reserva histórica sem barbeiro = consome um dos lugares).
     * @param  DateTimeImmutable  $inicio  Início da ocupação.
     * @param  DateTimeImmutable  $fim  Fim da ocupação.
     */
    public function __construct(
        public readonly ?int $barbeiroId,
        public readonly DateTimeImmutable $inicio,
        public readonly DateTimeImmutable $fim,
    ) {}
}
