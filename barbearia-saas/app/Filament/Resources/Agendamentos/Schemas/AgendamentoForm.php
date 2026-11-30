<?php

namespace App\Filament\Resources\Agendamentos\Schemas;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Servico;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class AgendamentoForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Dados do agendamento')
                    ->schema([
                        Select::make('cliente_id')
                            ->label('Cliente')
                            ->relationship(
                                name: 'cliente',
                                titleAttribute: 'nome',
                                modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query
                                    ->when(filled($get('barbearia_id')), fn (Builder $query): Builder => $query->where('barbearia_id', $get('barbearia_id')))
                                    ->orderBy('nome'),
                            )
                            ->searchable(['nome', 'telefone'])
                            ->preload()
                            ->required()
                            ->helperText('Pesquise por nome ou telefone.')
                            ->createOptionForm([
                                TextInput::make('nome')
                                    ->label('Nome')
                                    ->required()
                                    ->maxLength(150),
                                TextInput::make('telefone')
                                    ->label('Telefone (WhatsApp)')
                                    ->required()
                                    ->tel()
                                    ->maxLength(20),
                                TextInput::make('email')
                                    ->label('E-mail')
                                    ->email()
                                    ->nullable()
                                    ->maxLength(255),
                            ])
                            ->createOptionUsing(function (array $data, Select $component, Get $get): int {
                                $cliente = $component->getRelationship()->newModelInstance();
                                $cliente->fill($data);
                                $cliente->barbearia_id = $cliente->barbearia_id
                                    ?? $get('barbearia_id')
                                    ?? Barbearia::query()->first()?->id;
                                $cliente->save();

                                return $cliente->getKey();
                            }),
                        Select::make('barbeiro_id')
                            ->label('Barbeiro')
                            ->relationship(
                                name: 'barbeiro',
                                titleAttribute: 'nome',
                                modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query
                                    ->when(filled($get('barbearia_id')), fn (Builder $query): Builder => $query->where('barbearia_id', $get('barbearia_id')))
                                    ->orderBy('nome'),
                            )
                            ->searchable()
                            ->preload()
                            ->placeholder('Qualquer barbeiro disponível')
                            ->helperText('Opcional — em branco, qualquer barbeiro pode assumir.'),
                        DatePicker::make('data')
                            ->label('Data')
                            ->required()
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        TimePicker::make('horario_inicio')
                            ->label('Horário de início')
                            ->required()
                            ->seconds(false)
                            ->format('H:i'),
                        TimePicker::make('horario_fim')
                            ->label('Horário de fim')
                            ->required()
                            ->seconds(false)
                            ->format('H:i')
                            ->helperText('Estimado pela soma das durações dos serviços.'),
                        Select::make('status')
                            ->label('Status')
                            ->options(AgendamentoStatus::class)
                            ->default(AgendamentoStatus::Pendente)
                            ->live()
                            ->required(),
                        Select::make('origem')
                            ->label('Origem')
                            ->options(AgendamentoOrigem::class)
                            ->default(AgendamentoOrigem::Admin)
                            ->required()
                            ->helperText('Como o agendamento surgiu (bot WhatsApp, painel ou sistema).'),
                        Select::make('barbearia_id')
                            ->label('Barbearia')
                            ->relationship('barbearia', 'nome')
                            ->default(fn (): ?int => Barbearia::query()->first()?->id)
                            ->hidden(fn (): bool => Barbearia::query()->count() <= 1)
                            ->live()
                            ->required(),
                        Textarea::make('observacoes')
                            ->label('Observações')
                            ->columnSpanFull()
                            ->rows(3),
                        Textarea::make('cancelamento_motivo')
                            ->label('Motivo do cancelamento')
                            ->columnSpanFull()
                            ->rows(3)
                            ->visible(fn (Get $get): bool => $get->enum('status', AgendamentoStatus::class) === AgendamentoStatus::Cancelado),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Serviços')
                    ->description('Preço cobrado por serviço. O padrão é o preço atual do cadastro; ajuste se houver promoção.')
                    ->schema([
                        Repeater::make('servicos')
                            ->hiddenLabel()
                            ->schema([
                                Select::make('servico_id')
                                    ->label('Serviço')
                                    ->options(fn (Get $get): array => Servico::query()
                                        ->ativo()
                                        ->when(filled($get('../../barbearia_id')), fn (Builder $query): Builder => $query->where('barbearia_id', $get('../../barbearia_id')))
                                        ->orderBy('nome')
                                        ->pluck('nome', 'id')
                                        ->all())
                                    ->live()
                                    ->searchable()
                                    ->distinct()
                                    ->required()
                                    ->afterStateUpdated(static function (Set $set, ?string $state): void {
                                        $set('preco_cobrado', Servico::find($state)?->preco);
                                    }),
                                TextInput::make('preco_cobrado')
                                    ->label('Preço cobrado')
                                    ->numeric()
                                    ->minValue(0)
                                    ->prefix('R$ ')
                                    ->required(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Adicionar serviço')
                            ->itemLabel(fn (array $state): string => Servico::find($state['servico_id'] ?? null)?->nome ?? 'Novo serviço'),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Persiste os itens do Repeater de serviços no pivot `agendamento_servicos`,
     * incluindo o snapshot `preco_cobrado` de cada item.
     *
     * Usado pelas páginas Create/Edit (ver `handleRecordCreation` / `handleRecordUpdate`).
     *
     * @param  array<int, array<string, mixed>>  $items  Itens já em formato lista (dehydrated pelo Repeater).
     */
    public static function syncServicos(Agendamento $record, array $items): void
    {
        $payload = [];

        foreach ($items as $item) {
            $servicoId = $item['servico_id'] ?? null;

            if (blank($servicoId)) {
                continue;
            }

            $payload[$servicoId] = [
                'preco_cobrado' => (float) ($item['preco_cobrado'] ?? 0),
            ];
        }

        $record->servicos()->sync($payload);
    }
}
