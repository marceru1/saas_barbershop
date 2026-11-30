<?php

namespace App\Filament\Resources\Conversas\Tables;

use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ConversasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cliente.nome')
                    ->label('Cliente')
                    ->description(fn ($record): ?string => $record->cliente?->telefone)
                    ->searchable(['cliente.nome', 'cliente.telefone'])
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('modo')
                    ->label('Modo')
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('canal')
                    ->label('Canal')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('tentativas_llm')
                    ->label('Tentativas LLM')
                    ->numeric()
                    ->alignCenter(),
                TextColumn::make('created_at')
                    ->label('Criada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(ConversaStatus::class),
                SelectFilter::make('modo')
                    ->label('Modo')
                    ->options(ConversaModo::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
