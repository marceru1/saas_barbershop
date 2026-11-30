<?php

namespace App\Scheduling;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Entrada plana da AvailabilityEngine (D3) — um dia de uma barbearia.
 *
 * A Action de agendamento monta esta query com dados do banco (barbeiros
 * ativos, horários do dia, agendamentos ativos) e a engine calcula os slots;
 * nada aqui conhece Eloquent.
 *
 * Formatos aceitos: datas como string 'Y-m-d' ou DateTimeImmutable; horários
 * como 'H:i', 'H:i:s' ou já convertidos pelo cast `datetime:H:i` (Carbon).
 */
final class AvailabilityQuery
{
    /**
     * @param  DateTimeImmutable|string  $data  Dia consultado ('Y-m-d' ou objeto).
     * @param  int  $duracaoMinutos  Σ duração dos serviços selecionados (horario_fim).
     * @param  int  $passoMinutos  Passo da grade = `intervalo_agendamento` da barbearia.
     * @param  string|DateTimeInterface  $abertura  Abertura da barbearia.
     * @param  string|DateTimeInterface  $fechamento  Fechamento da barbearia.
     * @param  list<string>  $diasFuncionamento  Valores de App\Enums\DiaSemana ('mon'...'sun').
     * @param  int|null  $barbeiroId  Barbeiro consultado. null = "qualquer barbeiro"
     *                                (retorna o primeiro barbeiro livre por slot).
     * @param  list<array{barbeiro_id: int|string, inicio: string|DateTimeInterface, fim: string|DateTimeInterface}>  $janelasBarbeiros
     *                                                                                                                                   Janelas de trabalho dos barbeiros naquele dia
     *                                                                                                                                   (de `barbeiro_horarios`, já filtradas por dia/ativo).
     * @param  list<BusyInterval>  $ocupados  Intervalos ocupados (agendamentos ativos do dia).
     * @param  DateTimeImmutable|null  $agora  "Agora" injetável para cortar slots já iniciados;
     *                                         null = sem Corte (todo o futuro do dia).
     * @param  int  $bufferMinutos  Antecedência mínima em minutos aplicada sobre "agora" (default 0).
     */
    public function __construct(
        public readonly DateTimeImmutable|string $data,
        public readonly int $duracaoMinutos,
        public readonly int $passoMinutos,
        public readonly string|DateTimeInterface $abertura,
        public readonly string|DateTimeInterface $fechamento,
        public readonly array $diasFuncionamento,
        public readonly ?int $barbeiroId = null,
        public readonly array $janelasBarbeiros = [],
        public readonly array $ocupados = [],
        public readonly ?DateTimeImmutable $agora = null,
        public readonly int $bufferMinutos = 0,
    ) {}
}
