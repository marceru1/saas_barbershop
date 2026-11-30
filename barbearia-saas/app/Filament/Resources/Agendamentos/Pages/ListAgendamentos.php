<?php

namespace App\Filament\Resources\Agendamentos\Pages;

use App\Filament\Resources\Agendamentos\AgendamentoResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class ListAgendamentos extends ListRecords
{
    protected static string $resource = AgendamentoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('hoje')
                ->label(function (): string {
                    $dataHoje = Carbon::today()->toDateString();

                    return data_get($this->tableFilters ?? [], 'data.data') === $dataHoje
                        ? 'Mostrar todas as datas'
                        : 'Agendamentos de hoje';
                })
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color(function (): string {
                    $dataHoje = Carbon::today()->toDateString();

                    return data_get($this->tableFilters ?? [], 'data.data') === $dataHoje
                        ? 'primary'
                        : 'gray';
                })
                ->action(function (ListAgendamentos $livewire): void {
                    $filters = $livewire->tableFilters ?? [];
                    $dataHoje = Carbon::today()->toDateString();

                    if ((data_get($filters, 'data.data') ?? null) === $dataHoje) {
                        Arr::forget($filters, 'data');
                    } else {
                        $filters['data'] = ['data' => $dataHoje];
                    }

                    $livewire->tableFilters = $filters;
                    $livewire->tableDeferredFilters = $filters;
                }),
            Action::make('create')
                ->label('Novo agendamento')
                ->icon(Heroicon::OutlinedPlus)
                ->url(static::getResource()::getUrl('create')),
        ];
    }
}
