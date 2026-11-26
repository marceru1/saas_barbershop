<?php

namespace App\Filament\Widgets;

use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use App\Models\Cliente;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * Financeiro — Filament v5 StatsOverviewWidget.
 *
 * Como a receita é somada: JOIN direto na tabela pivot
 * `agendamento_servicos` (coluna `preco_cobrado`, snapshot do preço),
 * filtrando agendamentos `AgendamentoStatus::Concluido` por data.
 *
 *   SELECT SUM(agendamento_servicos.preco_cobrado)
 *   FROM agendamento_servicos
 *   JOIN agendamentos ON agendamentos.id = agendamento_servicos.agendamento_id
 *   WHERE status = 'concluido' AND <período>
 *
 * Alternativa (`Agendamento::...->with('servicos')` + sum do pivot) também
 * funciona, mas o JOIN é 1 query só e não hidrata modelos. Nota: o banco
 * sqlite atual não tem linhas na pivot (seed não anexa serviços), então os
 * valores ficam R$ 0,00 até a pivot ser populada.
 */
class ReceitaStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected function getStats(): array
    {
        $inicioMes = now()->startOfMonth()->toDateTimeString();
        $fimMes = now()->endOfMonth()->toDateTimeString();

        $receitaHoje = $this->receita(
            today()->startOfDay()->toDateTimeString(),
            today()->endOfDay()->toDateTimeString(),
        );

        $receitaMes = $this->receita($inicioMes, $fimMes);

        $concluidosNoMes = Agendamento::query()
            ->where('status', AgendamentoStatus::Concluido->value)
            ->whereBetween('data', [$inicioMes, $fimMes])
            ->count();

        $ticketMedio = $concluidosNoMes > 0 ? round($receitaMes / $concluidosNoMes, 2) : 0.0;

        return [
            Stat::make('Receita (hoje)', $this->formatarReais($receitaHoje))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->description('Concluídos hoje · ' . today()->format('d/m')),

            Stat::make('Receita do mês', $this->formatarReais($receitaMes))
                ->icon('heroicon-o-calculator')
                ->color('primary')
                ->description('Mês corrente · ' . now()->format('m/Y')),

            Stat::make('Ticket médio', $this->formatarReais($ticketMedio))
                ->icon('heroicon-o-receipt-percent')
                ->color('warning')
                ->description('Média por agendamento concluído no mês'),

            Stat::make('Clientes novos', Cliente::query()
                ->whereBetween('created_at', [$inicioMes, $fimMes])
                ->count())
                ->icon('heroicon-o-user-plus')
                ->color('info')
                ->description('Cadastros no mês corrente'),
        ];
    }

    /**
     * Soma `preco_cobrado` de agendamentos concluídos entre as datas (datetime strings).
     */
    private function receita(string $de, string $ate): float
    {
        return (float) DB::table('agendamento_servicos')
            ->join('agendamentos', 'agendamentos.id', '=', 'agendamento_servicos.agendamento_id')
            ->whereBetween('agendamentos.data', [$de, $ate])
            ->where('agendamentos.status', AgendamentoStatus::Concluido->value)
            ->sum('agendamento_servicos.preco_cobrado');
    }

    private function formatarReais(float $valor): string
    {
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }
}
