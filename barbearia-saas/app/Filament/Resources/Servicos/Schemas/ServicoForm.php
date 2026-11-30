<?php

namespace App\Filament\Resources\Servicos\Schemas;

use App\Models\Barbearia;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ServicoForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Dados do serviço')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('nome')
                            ->label('Nome')
                            ->required()
                            ->maxLength(150)
                            ->columnSpanFull(),
                        Textarea::make('descricao')
                            ->label('Descrição')
                            ->maxLength(65535)
                            ->columnSpanFull(),
                        TextInput::make('preco')
                            ->label('Preço')
                            ->numeric()
                            ->prefix('R$')
                            ->required()
                            ->minValue(0),
                        TextInput::make('duracao_minutos')
                            ->label('Duração')
                            ->numeric()
                            ->suffix('min')
                            ->required()
                            ->minValue(1),
                        Select::make('categoria')
                            ->label('Categoria')
                            ->options([
                                'Corte' => 'Corte',
                                'Barba' => 'Barba',
                                'Química' => 'Química',
                                'Combo' => 'Combo',
                            ])
                            ->searchable()
                            ->preload()
                            ->placeholder('—'),
                        Toggle::make('ativo')
                            ->label('Ativo')
                            ->default(true),
                        Select::make('barbearia_id')
                            ->label('Barbearia')
                            ->relationship('barbearia', 'nome')
                            ->required()
                            ->default(fn (): ?int => Barbearia::query()->value('id'))
                            ->visible(fn (): bool => Barbearia::query()->count() > 1),
                    ]),
            ]);
    }
}
