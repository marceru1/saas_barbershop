<?php

namespace App\Filament\Resources\Agendamentos\Tables;

use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class AgendamentosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('data')
                    ->label('Data')
                    ->date('d/m/Y')
                    ->sortable()
                    ->description(fn (Agendamento $record): ?string => $record->data?->isToday() ? 'Hoje' : null),
                TextColumn::make('horario_inicio')
                    ->label('Horário')
                    ->sortable()
                    ->formatStateUsing(function (Agendamento $record, mixed $state): string {
                        $formatar = fn (mixed $valor): string => $valor instanceof \DateTimeInterface
                            ? $valor->format('H:i')
                            : (string) $valor;

                        return ($formatar($state) ?: '—') . ' – ' . ($formatar($record->horario_fim) ?: '—');
                    }),
                TextColumn::make('cliente.nome')
                    ->label('Cliente')
                    ->description(fn (Agendamento $record): ?string => $record->cliente?->telefone)
                    ->searchable(['cliente.nome', 'cliente.telefone'])
                    ->sortable(),
                TextColumn::make('barbeiro.nome')
                    ->label('Barbeiro')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('servicos.nome')
                    ->label('Serviços')
                    ->badge()
                    ->placeholder('Sem serviços'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('total')
                    ->label('Total')
                    ->state(fn (Agendamento $record): float => $record->totalServicos())
                    ->money('BRL')
                    ->alignEnd(),
                TextColumn::make('origem')
                    ->label('Origem')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('observacoes')
                    ->label('Observações')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByDesc('data')
                ->orderByDesc('horario_inicio'))
            ->filters([
                Filter::make('status')
                    ->label('Status')
                    ->form([
                        ToggleButtons::make('status')
                            ->label('Status')
                            ->options(AgendamentoStatus::class)
                            ->grouped()
                            ->columnSpanFull(),
                    ])
                    ->query(fn (Builder $query, array $state): Builder => filled($state['status'] ?? null)
                        ? $query->where('status', $state['status'])
                        : $query)
                    ->indicateUsing(fn (array $state): ?Indicator => blank($state['status'] ?? null)
                        ? null
                        : Indicator::make('Status: ' . (AgendamentoStatus::tryFrom($state['status'])?->label() ?? $state['status']))),
                SelectFilter::make('barbeiro')
                    ->label('Barbeiro')
                    ->relationship('barbeiro', 'nome')
                    ->searchable()
                    ->preload(),
                Filter::make('data')
                    ->label('Data')
                    ->form([
                        DatePicker::make('data')
                            ->label('Data')
                            ->columnSpanFull(),
                    ])
                    ->query(fn (Builder $query, array $state): Builder => filled($state['data'] ?? null)
                        ? $query->whereDate('data', $state['data'])
                        : $query)
                    ->indicateUsing(fn (array $state): ?Indicator => blank($state['data'] ?? null)
                        ? null
                        : Indicator::make('Data: ' . Carbon::parse($state['data'])->format('d/m/Y'))),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                EditAction::make(),
                self::confirmarAction(),
                self::iniciarAction(),
                self::concluirAction(),
                self::cancelarAction(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Ação: pendente → confirmado. */
    public static function confirmarAction(): Action
    {
        return Action::make('confirmar')
            ->label('Confirmar')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Confirma a presença do cliente e garante este horário?')
            ->visible(fn (Agendamento $record): bool => $record->status === AgendamentoStatus::Pendente)
            ->action(function (Agendamento $record): void {
                $record->update(['status' => AgendamentoStatus::Confirmado]);

                Notification::make()
                    ->title('Agendamento confirmado')
                    ->success()
                    ->send();
            });
    }

    /** Ação: confirmado → em_andamento. */
    public static function iniciarAction(): Action
    {
        return Action::make('iniciar')
            ->label('Iniciar atendimento')
            ->icon(Heroicon::OutlinedPlay)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (Agendamento $record): bool => $record->status === AgendamentoStatus::Confirmado)
            ->action(function (Agendamento $record): void {
                $record->update(['status' => AgendamentoStatus::EmAndamento]);

                Notification::make()
                    ->title('Atendimento iniciado')
                    ->success()
                    ->send();
            });
    }

    /** Ação: em_andamento → concluido (registra a visita do cliente). */
    public static function concluirAction(): Action
    {
        return Action::make('concluir')
            ->label('Concluir')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Ao concluir, a visita do cliente será registrada (contagem de visitas e última visita).')
            ->visible(fn (Agendamento $record): bool => $record->status === AgendamentoStatus::EmAndamento)
            ->action(function (Agendamento $record): void {
                $record->update(['status' => AgendamentoStatus::Concluido]);
                $record->cliente?->registrarVisita();

                Notification::make()
                    ->title('Agendamento concluído')
                    ->body('A visita do cliente foi registrada.')
                    ->success()
                    ->send();
            });
    }

    /** Ação: qualquer status em aberto → cancelado (exige motivo). */
    public static function cancelarAction(): Action
    {
        return Action::make('cancelar')
            ->label('Cancelar')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->schema([
                Textarea::make('cancelamento_motivo')
                    ->label('Motivo do cancelamento')
                    ->required()
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->requiresConfirmation()
            ->modalSubmitActionLabel('Confirmar cancelamento')
            ->visible(fn (Agendamento $record): bool => in_array(
                $record->status,
                [
                    AgendamentoStatus::Concluido,
                    AgendamentoStatus::Cancelado,
                ],
                strict: true,
            ) === false)
            ->action(function (Agendamento $record, array $data): void {
                $record->update([
                    'status' => AgendamentoStatus::Cancelado,
                    'cancelamento_motivo' => $data['cancelamento_motivo'] ?? null,
                ]);

                Notification::make()
                    ->title('Agendamento cancelado')
                    ->danger()
                    ->send();
            });
    }
}
