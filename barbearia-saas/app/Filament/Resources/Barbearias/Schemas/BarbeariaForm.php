<?php

namespace App\Filament\Resources\Barbearias\Schemas;

use App\Enums\DiaSemana;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class BarbeariaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Identificação')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('nome')
                            ->label('Nome')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('slug')
                            ->label('Slug')
                            ->required()
                            ->maxLength(150)
                            ->unique(ignoreRecord: true)
                            ->hint('Usado nas URLs da barbearia.')
                            ->suffixAction(
                                Action::make('gerarSlug')
                                    ->icon(Heroicon::OutlinedArrowPath)
                                    ->label('Gerar do nome')
                                    ->color('gray')
                                    ->action(function (Get $get, Set $set): void {
                                        $slug = Str::slug((string) $get('nome'));

                                        if (blank($slug)) {
                                            return;
                                        }

                                        $set('slug', $slug);
                                    }),
                            ),
                        TextInput::make('telefone')
                            ->label('Telefone')
                            ->tel()
                            ->maxLength(20)
                            ->placeholder('(00) 00000-0000'),
                        TimePicker::make('horario_abertura')
                            ->label('Abertura')
                            ->seconds(false)
                            ->default('08:00'),
                        TimePicker::make('horario_fechamento')
                            ->label('Fechamento')
                            ->seconds(false)
                            ->default('19:00'),
                        CheckboxList::make('dias_funcionamento')
                            ->label('Dias de funcionamento')
                            ->options(DiaSemana::class)
                            ->required()
                            ->columns(7)
                            ->columnSpanFull(),
                        TextInput::make('intervalo_agendamento')
                            ->label('Intervalo entre agendamentos')
                            ->numeric()
                            ->suffix('min')
                            ->default(30)
                            ->minValue(5)
                            ->maxValue(240),
                        Toggle::make('ativa')
                            ->label('Ativa')
                            ->default(true),
                        Textarea::make('endereco')
                            ->label('Endereço')
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ]),
                Fieldset::make('Integração WhatsApp')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('evolution_instance_id')
                            ->label('ID da instância (Evolution API)')
                            ->required()
                            ->maxLength(100)
                            ->hint('Preenchido automaticamente pelo sistema ao provisionar o WhatsApp.'),
                        TextInput::make('evolution_instance_key')
                            ->label('Chave da instância (Evolution API)')
                            ->maxLength(255)
                            ->hint('Preenchida automaticamente pelo sistema (armazenamento criptografado).'),
                    ]),
            ]);
    }
}
