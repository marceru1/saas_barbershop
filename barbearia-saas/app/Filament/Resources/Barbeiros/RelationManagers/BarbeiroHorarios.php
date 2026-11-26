<?php

namespace App\Filament\Resources\Barbeiros\RelationManagers;

use App\Enums\DiaSemana;
use App\Models\Barbeiro;
use App\Models\BarbeiroHorario;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BarbeiroHorarios extends RelationManager
{
    protected static string $relationship = 'horarios';

    protected static ?string $modelLabel = 'Horário de trabalho';

    protected static ?string $pluralLabel = 'Horários de trabalho';

    protected static ?string $pluralModelLabel = 'Horários de trabalho';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('dia_semana')
                    ->label('Dia da semana')
                    ->options(DiaSemana::class)
                    ->required()
                    ->rule(function ($livewire, ?Model $record, mixed $state): string|bool {
                        // No relation manager, o barbeiro "dono" é obtido da
                        // página que o contém (EditBarbeiro / EditRecord).
                        $barbeiro = (is_object($livewire) && method_exists($livewire, 'getRecord'))
                            ? $livewire->getRecord()
                            : null;

                        if (! $barbeiro instanceof Barbeiro) {
                            return true;
                        }

                        // Valida a unique(barbeiro_id, dia_semana) da tabela.
                        $existe = BarbeiroHorario::query()
                            ->where('barbeiro_id', $barbeiro->getKey())
                            ->where('dia_semana', $state)
                            ->when(
                                $record?->getKey(),
                                fn (Builder $query, $key) => $query->whereKeyNot($key),
                            )
                            ->exists();

                        return $existe
                            ? 'Já existe um horário de trabalho para este dia da semana.'
                            : true;
                    }),
                TimePicker::make('hora_inicio')
                    ->label('Início')
                    ->seconds(false)
                    ->required(),
                TimePicker::make('hora_fim')
                    ->label('Término')
                    ->seconds(false)
                    ->required(),
                Toggle::make('ativo')
                    ->label('Ativo')
                    ->default(true),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('dia_semana')
                    ->label('Dia')
                    ->badge()
                    ->color('info')
                    ->sortable(),
                TextColumn::make('hora_inicio')
                    ->label('Início')
                    ->sortable(),
                TextColumn::make('hora_fim')
                    ->label('Fim')
                    ->sortable(),
                TextColumn::make('ativo')
                    ->label('Ativo')
                    ->state(fn (BarbeiroHorario $record): string => $record->ativo ? 'Ativo' : 'Inativo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Ativo' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativo'),
            ])
            ->headerActions([
                CreateAction::make()->label('Adicionar horário'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
