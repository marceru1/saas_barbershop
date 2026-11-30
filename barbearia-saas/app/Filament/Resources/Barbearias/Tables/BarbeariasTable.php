<?php

namespace App\Filament\Resources\Barbearias\Tables;

use App\Models\Barbearia;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BarbeariasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('telefone')
                    ->label('Telefone')
                    ->placeholder('—'),
                TextColumn::make('ativa')
                    ->label('Ativa')
                    ->state(fn (Barbearia $record): string => $record->ativa ? 'Ativa' : 'Inativa')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Ativa' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('ativa')
                    ->label('Ativa'),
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
