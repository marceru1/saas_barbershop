<?php

namespace App\Filament\Resources\Clientes\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ClienteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Dados do cliente')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextEntry::make('nome')
                            ->label('Nome'),
                        TextEntry::make('telefone')
                            ->label('Telefone'),
                        TextEntry::make('email')
                            ->label('E-mail')
                            ->placeholder('—'),
                        TextEntry::make('data_nascimento')
                            ->label('Data de nascimento')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('total_visitas')
                            ->label('Total de visitas')
                            ->numeric()
                            ->badge()
                            ->color('success'),
                        TextEntry::make('ultima_visita')
                            ->label('Última visita')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('barbearia.nome')
                            ->label('Barbearia')
                            ->placeholder('—'),
                        TextEntry::make('created_at')
                            ->label('Cadastrado em')
                            ->date('d/m/Y H:i'),
                        TextEntry::make('observacoes')
                            ->label('Observações')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
