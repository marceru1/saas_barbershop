<?php

namespace App\Filament\Resources\Barbeiros\Schemas;

use App\Models\Barbearia;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class BarbeiroForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Dados do barbeiro')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('nome')
                            ->label('Nome')
                            ->required()
                            ->maxLength(150)
                            ->columnSpanFull(),
                        TextInput::make('telefone')
                            ->label('Telefone')
                            ->tel()
                            ->maxLength(20)
                            ->placeholder('(00) 00000-0000'),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('comissao_percentual')
                            ->label('Comissão')
                            ->numeric()
                            ->suffix('%')
                            ->default(0)
                            ->minValue(0)
                            ->maxValue(100),
                        Toggle::make('ativo')
                            ->label('Ativo')
                            ->default(true),
                        TagsInput::make('especialidades')
                            ->label('Especialidades')
                            ->placeholder('Corte, Barba, Coloração…')
                            ->columnSpanFull(),
                        Select::make('user_id')
                            ->label('Usuário do painel')
                            ->hint('Acesso do barbeiro ao painel (opcional).')
                            ->relationship(
                                'user',
                                'name',
                                modifyQueryUsing: fn (Builder $query, ?Get $get) => $query
                                    ->when(
                                        $userId = $get('barbearia_id'),
                                        fn (Builder $query, int $userId) => $query
                                            ->where('barbearia_id', $userId),
                                    )
                                    ->orderBy('name'),
                            )
                            ->searchable()
                            ->preload()
                            ->placeholder('— nenhum —'),
                        Select::make('barbearia_id')
                            ->label('Barbearia')
                            ->relationship('barbearia', 'nome')
                            ->required()
                            ->live()
                            ->default(fn (): ?int => Barbearia::query()->value('id'))
                            ->visible(fn (): bool => Barbearia::query()->count() > 1),
                    ]),
            ]);
    }
}
