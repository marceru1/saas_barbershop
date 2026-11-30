<?php

namespace App\Actions\Agendamento;

use App\Models\Barbearia;
use App\Models\Servico;
use App\Scheduling\AvailabilityEngine;
use App\Scheduling\Slot;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Consulta de disponibilidade de um dia para o bot/API (D3, Task 1.2).
 *
 * Busca no banco (barbeiros ativos, horários do dia, agendamentos ativos),
 * alimenta a engine pura e devolve os slots agrupados por hora. A camada de
 * API (Resources, D5) mapeia este retorno para o contrato camelCase.
 */
final class ConsultarDisponibilidadeAction
{
    public function __construct(
        private readonly AvailabilityEngine $engine,
        private readonly MontaQueryDisponibilidade $montaQuery,
    ) {}

    /**
     * @param  list<int>  $servicoIds  Serviços ativos da barbearia (Σ das durações define o fim do slot).
     * @param  int|null  $barbeiroId  Barbeiro específico; null = qualquer barbeiro (primeiro livre).
     * @param  DateTimeInterface|null  $agora  Injetável para testes; null = agora de verdade.
     * @return array{data: string, total_slots: int, slots: list<array{inicio: string, fim: string, barbeiro_id: int|null}>, por_hora: array<string, list<string>>}
     *
     * @throws \InvalidArgumentException serviços/barbeiro/data inválidos.
     */
    public function execute(Barbearia $barbearia, string $data, array $servicoIds, ?int $barbeiroId = null, ?DateTimeInterface $agora = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $servicoIds)));

        if ($ids === []) {
            throw new \InvalidArgumentException('Informe ao menos um serviço.');
        }

        $servicos = $this->servicosValidos($barbearia, $ids);
        $duracaoMinutos = (int) $servicos->sum('duracao_minutos');

        $consulta = $this->montaQuery->montar(
            $barbearia,
            $data,
            $duracaoMinutos,
            $barbeiroId,
            $agora === null ? null : DateTimeImmutable::createFromInterface($agora),
        );

        $porHora = [];

        $slots = array_map(function (Slot $slot) use (&$porHora): array {
            $inicio = $slot->start->format('H:i');
            $porHora[$slot->start->format('H')][] = $inicio;

            return [
                'inicio' => $inicio,
                'fim' => $slot->end->format('H:i'),
                'barbeiro_id' => $slot->barbeiroId,
            ];
        }, $this->engine->slots($consulta));

        ksort($porHora);

        return [
            'data' => $data,
            'total_slots' => count($slots),
            'slots' => $slots,
            'por_hora' => $porHora,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Servico>
     */
    private function servicosValidos(Barbearia $barbearia, array $ids): Collection
    {
        $servicos = Servico::query()
            ->where('barbearia_id', $barbearia->id)
            ->where('ativo', true)
            ->whereIn('id', $ids)
            ->get();

        if ($servicos->count() !== count($ids)) {
            throw new \InvalidArgumentException('Serviço inválido ou inativo para esta barbearia.');
        }

        return $servicos;
    }
}
