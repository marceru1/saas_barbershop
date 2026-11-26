<?php

namespace App\Filament\Widgets;

use App\Models\Agendamento;
use Filament\Widgets\ChartWidget;

/**
 * Filament v5 ChartWidget (vendor/filament/widgets/src/ChartWidget.php):
 * `getData()` no formato Chart.js (`labels` + `datasets`), `getType()` para
 * o tipo (BarChartWidget está deprecado na v5 — usa-se `return 'bar';`) e
 * `protected string $color` (primary = amber, cor do painel).
 */
class AgendamentosChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected int | string | array $columnSpan = 'full';

    protected ?string $heading = 'Agendamentos · últimos 14 dias';

    protected string $color = 'primary';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $inicio = today()->subDays(13); // hoje incluso
        $fim = today();

        // DATE(data) porque o sqlite guarda 'Y-m-d H:i:s' — DATE() devolve 'Y-m-d'
        $contagens = Agendamento::query()
            ->whereBetween('data', [
                $inicio->startOfDay()->toDateTimeString(),
                $fim->endOfDay()->toDateTimeString(),
            ])
            ->selectRaw('DATE(data) as dia, COUNT(*) as total')
            ->groupByRaw('DATE(data)')
            ->pluck('total', 'dia');

        $labels = [];
        $valores = [];

        for ($dia = $inicio->copy(); $dia->lessThanOrEqualTo($fim); $dia->addDay()) {
            $labels[] = $dia->format('d/m');
            $valores[] = (int) ($contagens[$dia->toDateString()] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Agendamentos',
                    'data' => $valores,
                ],
            ],
            'labels' => $labels,
        ];
    }
}
