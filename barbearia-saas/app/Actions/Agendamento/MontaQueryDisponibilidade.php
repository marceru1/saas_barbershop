<?php

namespace App\Actions\Agendamento;

use App\Enums\DiaSemana;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Scheduling\AvailabilityQuery;
use App\Scheduling\BusyInterval;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Monta a AvailabilityQuery (D3) para um dia a partir do banco: barbeiros
 * ativos, horários daquele dia e agendamentos ativos do dia.
 *
 * Compartilhada por ConsultarDisponibilidadeAction e CriarAgendamentoAction
 * (a segunda chama de novo DENTRO da transação para revalidar com dados
 * frescos sob lockForUpdate). O cálculo em si é da engine pura.
 */
final class MontaQueryDisponibilidade
{
    /**
     * @param  int  $duracaoMinutos  Σ duração dos serviços selecionados.
     * @param  int|null  $barbeiroId  Barbeiro consultado; null = qualquer barbeiro.
     * @param  DateTimeImmutable|null  $agora  "Agora" injetável (corte de slots iniciados).
     */
    public function montar(Barbearia $barbearia, string $data, int $duracaoMinutos, ?int $barbeiroId = null, ?DateTimeImmutable $agora = null): AvailabilityQuery
    {
        $dia = CarbonImmutable::createFromFormat('!Y-m-d', $data);

        if ($dia === false) {
            throw new \InvalidArgumentException("Data inválida: '{$data}' (esperado 'Y-m-d').");
        }

        $diaSemana = DiaSemana::tryFrom(strtolower($dia->format('D')));

        if ($diaSemana === null) {
            throw new \InvalidArgumentException("Data inválida: '{$data}'.");
        }

        $barbeiros = Barbeiro::query()
            ->where('barbearia_id', $barbearia->id)
            ->where('ativo', true)
            // Ordem estável: para reservas "qualquer barbeiro" a regra é o
            // primeiro barbeiro livre NA ORDEM em que as janelas chegam (D3).
            ->orderBy('id')
            ->when($barbeiroId !== null, fn (Builder $consulta) => $consulta->where('id', $barbeiroId))
            ->with(['horarios' => fn (HasMany $consulta) => $consulta
                ->where('dia_semana', $diaSemana->value)
                ->where('ativo', true)])
            ->get();

        // Barbeiro pedido não existe/inativo/fora da barbearia.
        if ($barbeiroId !== null && $barbeiros->isEmpty()) {
            throw new \InvalidArgumentException('Barbeiro inválido para esta barbearia.');
        }

        $janelas = [];

        foreach ($barbeiros as $barbeiro) {
            foreach ($barbeiro->horarios as $horario) {
                $janelas[] = [
                    'barbeiro_id' => (int) $barbeiro->id,
                    'inicio' => $horario->hora_inicio, // cast datetime:H:i (Carbon)
                    'fim' => $horario->hora_fim,
                ];
            }
        }

        $ocupados = Agendamento::query()
            ->where('barbearia_id', $barbearia->id)
            ->porData($data)
            ->ativos()
            ->get()
            ->map(fn (Agendamento $agendamento): BusyInterval => new BusyInterval(
                $agendamento->barbeiro_id === null
                    ? null // reserva "qualquer barbeiro" ainda não resolvida → bloqueia todos
                    : (int) $agendamento->barbeiro_id,
                self::ancorarHoraNoDia($dia, $agendamento->horario_inicio),
                self::ancorarHoraNoDia($dia, $agendamento->horario_fim),
            ))
            ->all();

        return new AvailabilityQuery(
            data: $dia,
            duracaoMinutos: $duracaoMinutos,
            passoMinutos: max(1, (int) $barbearia->intervalo_agendamento),
            abertura: $barbearia->horario_abertura, // cast datetime:H:i (Carbon)
            fechamento: $barbearia->horario_fechamento,
            diasFuncionamento: array_values($barbearia->dias_funcionamento ?? []),
            barbeiroId: $barbeiroId,
            janelasBarbeiros: $janelas,
            ocupados: $ocupados,
            agora: $agora,
        );
    }

    /**
     * A hora chega como Carbon (cast `datetime:H:i`, com data de base do
     * cadastro) — extraímos a hora do dia e ancoramos no dia consultado.
     */
    private static function ancorarHoraNoDia(CarbonImmutable $dia, mixed $hora): DateTimeImmutable
    {
        $hoje = Carbon::parse($hora);

        $ancorado = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $dia->format('Y-m-d').' '.$hoje->format('H:i:s'),
            $dia->getTimezone(),
        );

        if ($ancorado === false) {
            throw new \InvalidArgumentException("Horário inválido na base: '{$hora}'.");
        }

        return $ancorado;
    }
}
