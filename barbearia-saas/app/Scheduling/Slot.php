<?php

namespace App\Scheduling;

use DateTimeImmutable;

/**
 * Slot de agendamento calculado pela AvailabilityEngine (D3).
 */ final class Slot
{
    /**
     * @param  DateTimeImmutable  $start  Início do slot (janela do dia da barbearia/barbeiro).
     * @param  DateTimeImmutable  $end  Fim do slot (= início + Σ duração dos serviços).
     * @param  int|null  $barbeiroId  Barbeiro do slot. Reserva "qualquer barbeiro" resolve
     *                                para o primeiro barbeiro livre; null só acontece quando
     *                                a barbearia não tem nenhum horário de barbeiro cadastrado.
     */
    public function __construct(
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly ?int $barbeiroId = null,
    ) {}
}
