<?php

namespace App\Filament\Resources\Servicos\Schemas;

use App\Models\Servico;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ServicoInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Detalhes do serviço')
                    ->label('Detalhes do serviço')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextEntry::make('nome')
                            ->label('Nome'),
                        TextEntry::make('categoria')
                            ->label('Categoria')
                            ->badge()
                            ->color('info')
                            ->placeholder('—'),
                        TextEntry::make('preco')
                            ->label('Preço')
                            ->money('BRL', locale: 'pt_BR'),
                        TextEntry::make('duracao_minutos')
                            ->label('Duração')
                            ->numeric()
                            ->suffix(' min'),
                        TextEntry::make('ativo')
                            ->label('Ativo')
                            ->state(fn (Servico $record): string => $record->ativo ? 'Ativo' : 'Inativo')
                            ->badge()
                            ->color(fn (string $state): string => $state === 'Ativo' ? 'success' : 'danger'),
                        TextEntry::make('descricao')
                            ->label('Descrição')
                            ->placeholder('—')
                            ->columnSpanFull(),
                        TextEntry::make('created_at')
                            ->label('Criado em')
                            ->date('d/m/Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Atualizado em')
                            ->date('d/m/Y H:i'),
                    ]),
            ]);
    }
}
