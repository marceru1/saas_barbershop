<?php

namespace App\Filament\Widgets;

use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Resumo da agenda de hoje — Filament v5 StatsOverviewWidget.
 *
 * Filament v5 (verificado em vendor/filament/widgets/src):
 * `Stat::make($label, $value)` + fluente `icon()`/`color()`/`description()`.
 *
 * Consulta global (sem filtro de sessão):
 * `BelongsToBarbearia` só ativa com `session('barbearia_id')`, que não
 * existe no painel /admin (single-tenant MVP), então consulta direta é segura.
 */
class AgendaHojeStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $hoje = today();

        return [
            Stat::make('Agendamentos', Agendamento::query()->whereDate('data', $hoje)->count())
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->description('Hoje · ' . $hoje->format('d/m')),

            Stat::make('Agendados', Agendamento::query()->ativos()->whereDate('data', $hoje)->count())
                ->icon('heroicon-o-clock')
                ->color('info')
                ->description('Pendente + confirmado + em andamento'),

            Stat::make('Concluídos', Agendamento::query()
                ->whereDate('data', $hoje)
                ->where('status', AgendamentoStatus::Concluido->value)
                ->count())
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->description('Hoje · ' . $hoje->format('d/m')),

            Stat::make('Cancelados', Agendamento::query()
                ->whereDate('data', $hoje)
                ->where('status', AgendamentoStatus::Cancelado->value)
                ->count())
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->description('Hoje · ' . $hoje->format('d/m')),
        ];
    }
}
