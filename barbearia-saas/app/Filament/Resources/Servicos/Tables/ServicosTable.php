<?php

namespace App\Filament\Resources\Servicos\Tables;

use App\Models\Servico;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ServicosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('categoria')
                    ->label('Categoria')
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('preco')
                    ->label('Preço')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('duracao_minutos')
                    ->label('Duração')
                    ->numeric()
                    ->suffix(' min')
                    ->sortable(),
                TextColumn::make('ativo')
                    ->label('Ativo')
                    ->state(fn (Servico $record): string => $record->ativo ? 'Ativo' : 'Inativo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Ativo' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativo'),
            ])
            ->recordActions([
                ViewAction::make(),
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
