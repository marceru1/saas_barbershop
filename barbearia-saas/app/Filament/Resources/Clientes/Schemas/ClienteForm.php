<?php

namespace App\Filament\Resources\Clientes\Schemas;

use App\Models\Barbearia;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ClienteForm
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
                        TextInput::make('nome')
                            ->label('Nome')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('telefone')
                            ->label('Telefone')
                            ->tel()
                            ->required()
                            ->maxLength(20)
                            ->placeholder('(00) 00000-0000')
                            // Telefone é único por barbearia
                            // (espelha a unique(barbearia_id, telefone) da tabela).
                            ->scopedUnique(
                                modifyQueryUsing: fn (Builder $query, ?Get $get, ?Model $record): Builder => $query
                                    ->where('barbearia_id', $get('barbearia_id') ?? $record?->barbearia_id)
                                    ->when(
                                        $record?->getKey(),
                                        fn (Builder $query, $key) => $query->whereKeyNot($key),
                                    ),
                            ),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->maxLength(255),
                        DatePicker::make('data_nascimento')
                            ->label('Data de nascimento')
                            ->maxDate(now())
                            ->displayFormat('d/m/Y'),
                        Select::make('barbearia_id')
                            ->label('Barbearia')
                            ->relationship('barbearia', 'nome')
                            ->required()
                            ->default(fn (): ?int => Barbearia::query()->value('id'))
                            ->visible(fn (): bool => Barbearia::query()->count() > 1),
                        Textarea::make('observacoes')
                            ->label('Observações')
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
