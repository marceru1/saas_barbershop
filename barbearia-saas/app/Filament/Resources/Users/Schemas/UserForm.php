<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use App\Models\Barbearia;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Dados do usuário')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('E-mail')
                            ->email()
                            ->required()
                            ->maxLength(255),
                        TextInput::make('password')
                            ->label('Senha')
                            ->password()
                            ->revealable()
                            // Hash aplicado automaticamente pelo cast `hashed` do model.
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn ($state): bool => filled($state))
                            ->hint(fn (string $operation): ?string => $operation === 'edit'
                                ? 'Deixe vazio para não alterar a senha'
                                : null),
                        TextInput::make('telefone')
                            ->label('Telefone')
                            ->tel()
                            ->maxLength(20)
                            ->placeholder('(00) 00000-0000'),
                        Select::make('barbearia_id')
                            ->label('Barbearia')
                            ->relationship('barbearia', 'nome')
                            ->default(fn (): ?int => Barbearia::query()->value('id'))
                            ->visible(fn (): bool => Barbearia::query()->count() > 1),
                        Toggle::make('ativo')
                            ->label('Ativo')
                            ->default(true),
                        Fieldset::make('Permissões')
                            ->columnSpanFull()
                            ->components([
                                CheckboxList::make('roles')
                                    ->label('Funções')
                                    // Funções Bouncer (roles): admin / barbeiro.
                                    // A sincronização real acontece nas páginas
                                    // CreateUser / EditUser (BouncerFacade).
                                    ->options(collect(Role::cases())
                                        ->mapWithKeys(fn (Role $role): array => [
                                            $role->value => $role->label(),
                                        ])
                                        ->all())
                                    ->columns(2)
                                    ->columnSpanFull()
                                    ->afterStateHydrated(function (CheckboxList $component, ?User $record): void {
                                        // Bouncer::getRoles() já devolve os names das roles.
                                        $component->state($record?->getRoles()->all() ?? []);
                                    })
                                    ->live()
                                    ->hint('Atribuídas via Bouncer.'),
                            ]),
                    ]),
            ]);
    }
}
