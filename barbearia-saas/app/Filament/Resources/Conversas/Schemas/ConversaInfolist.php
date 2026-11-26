<?php

namespace App\Filament\Resources\Conversas\Schemas;

use App\Models\Conversa;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ConversaInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Conversa')
                    ->schema([
                        TextEntry::make('cliente.nome')->label('Cliente'),
                        TextEntry::make('cliente.telefone')->label('Telefone'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('modo')->label('Modo')->badge(),
                        TextEntry::make('canal')->label('Canal'),
                        TextEntry::make('tentativas_llm')->label('Tentativas de LLM (fallback: menu)'),
                        TextEntry::make('created_at')
                            ->label('Criada em')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Atualizada em')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('—'),
                    ])
                    ->columns(2),
            ]);
    }
}
