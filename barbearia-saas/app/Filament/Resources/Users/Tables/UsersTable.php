<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\Role;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('barbearia.nome')
                    ->label('Barbearia')
                    ->badge()
                    ->color('info')
                    ->placeholder('—'),
                TextColumn::make('roles')
                    ->label('Funções')
                    // Bouncer::getRoles() devolve Collection de NAMES (strings).
                    ->state(fn (User $record): array => $record
                        ->getRoles()
                        ->map(fn (string $role): string => Role::tryFrom($role)?->label() ?? $role)
                        ->values()
                        ->all())
                    ->badge()
                    ->color('primary')
                    ->placeholder('—'),
                TextColumn::make('ativo')
                    ->label('Ativo')
                    ->state(fn (User $record): string => $record->ativo ? 'Ativo' : 'Inativo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Ativo' ? 'success' : 'danger'),
            ])
            ->filters([
                TernaryFilter::make('ativo')
                    ->label('Ativo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
