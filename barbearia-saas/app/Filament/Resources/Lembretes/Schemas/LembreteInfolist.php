<?php

namespace App\Filament\Resources\Lembretes\Schemas;

use App\Models\Lembrete;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LembreteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Lembrete')
                    ->schema([
                        TextEntry::make('agendamento.cliente.nome')->label('Cliente'),
                        TextEntry::make('agendamento.data')
                            ->label('Data do agendamento')
                            ->dateTime('d/m/Y'),
                        TextEntry::make('agendamento.horario_inicio')->label('Horário'),
                        TextEntry::make('tipo')
                            ->label('Tipo')
                            ->badge(),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge(),
                        TextEntry::make('enviado_em')
                            ->label('Enviado em')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('—'),
                        TextEntry::make('erro_msg')
                            ->label('Erro')
                            ->placeholder('Sem erros'),
                        TextEntry::make('created_at')
                            ->label('Criado em')
                            ->dateTime('d/m/Y H:i'),
                    ])
                    ->columns(2),
            ]);
    }
}
