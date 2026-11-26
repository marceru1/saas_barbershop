<?php

namespace App\Filament\Resources\Conversas\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Timeline de mensagens da conversa — somente leitura.
 * As mensagens são produzidas pelo bot (WhatsApp), nunca pelo painel.
 */
class MensagensRelationManager extends RelationManager
{
    protected static string $relationship = 'mensagens';

    protected static ?string $title = 'Mensagens';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->heading('Mensagens')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->width('150px'),
                TextColumn::make('direcao')
                    ->label('Direção')
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('conteudo')
                    ->label('Conteúdo')
                    ->limit(120)
                    ->wrap(),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge(),
                TextColumn::make('processado_por')
                    ->label('Processado por')
                    ->badge()
                    ->placeholder('—'),
            ])
            ->defaultSort('created_at', 'asc')
            ->filters([
                //
            ])
            ->headerActions([
                //
            ])
            ->recordActions([
                //
            ])
            ->toolbarActions([
                //
            ]);
    }
}
