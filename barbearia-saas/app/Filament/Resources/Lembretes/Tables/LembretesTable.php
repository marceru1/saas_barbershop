<?php

namespace App\Filament\Resources\Lembretes\Tables;

use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Models\Lembrete;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LembretesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('agendamento.cliente.nome')
                    ->label('Agendamento')
                    ->description(fn (Lembrete $record): string => sprintf(
                        '%s às %s',
                        $record->agendamento?->data?->format('d/m/Y') ?? '—',
                        $record->agendamento?->horario_inicio ?? '—',
                    ))
                    ->searchable(['agendamento.cliente.nome', 'agendamento.cliente.telefone']),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('enviado_em')
                    ->label('Enviado em')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('erro_msg')
                    ->label('Erro')
                    ->limit(60)
                    ->wrap()
                    ->placeholder('—')
                    ->description(fn (Lembrete $record): ?string => $record->erro_msg ? 'Clique em Visualizar para ver o log completo' : null)
                    ->visible(fn (): bool => Lembrete::query()->whereNotNull('erro_msg')->exists()),
                TextColumn::make('created_at')
                    ->label('Criado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(LembreteStatus::class),
                SelectFilter::make('tipo')
                    ->label('Tipo')
                    ->options(LembreteTipo::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
