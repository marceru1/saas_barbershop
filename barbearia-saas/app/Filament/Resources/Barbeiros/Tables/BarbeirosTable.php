<?php

namespace App\Filament\Resources\Barbeiros\Tables;

use App\Models\Barbeiro;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BarbeirosTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('foto_path')
                    ->label('Foto')
                    ->circular()
                    ->defaultImageUrl(fn (Barbeiro $record): string => 'https://ui-avatars.com/api/?name='.urlencode($record->nome ?: 'B').'&background=D97706&color=fff&bold=true'),
                TextColumn::make('nome')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('telefone')
                    ->label('Telefone')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('comissao_percentual')
                    ->label('Comissão')
                    ->numeric(decimalPlaces: 2, locale: 'pt_BR')
                    ->suffix('%')
                    ->sortable(),
                TextColumn::make('ativo')
                    ->label('Ativo')
                    ->state(fn (Barbeiro $record): string => $record->ativo ? 'Ativo' : 'Inativo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Ativo' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativo'),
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
