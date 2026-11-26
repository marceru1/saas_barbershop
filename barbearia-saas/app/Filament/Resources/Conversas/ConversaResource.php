<?php

namespace App\Filament\Resources\Conversas;

use App\Filament\Resources\Conversas\Pages\ListConversas;
use App\Filament\Resources\Conversas\Pages\ViewConversa;
use App\Filament\Resources\Conversas\RelationManagers\MensagensRelationManager;
use App\Filament\Resources\Conversas\Schemas\ConversaForm;
use App\Filament\Resources\Conversas\Schemas\ConversaInfolist;
use App\Filament\Resources\Conversas\Tables\ConversasTable;
use App\Models\Conversa;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Resource somente leitura: conversas e mensagens são geradas pelo bot
 * WhatsApp; o painel apenas inspeciona e audita.
 */
class ConversaResource extends Resource
{
    protected static ?string $model = Conversa::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Conversas';

    protected static ?string $modelLabel = 'conversa';

    protected static ?string $pluralModelLabel = 'conversas';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['cliente', 'agendamento']);
    }

    public static function form(Schema $schema): Schema
    {
        return ConversaForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ConversaInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ConversasTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            MensagensRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConversas::route('/'),
            'view' => ViewConversa::route('/{record}'),
        ];
    }

    /**
     * Busca global: nome e telefone do cliente.
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['cliente.nome', 'cliente.telefone'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return "Conversa #{$record->id} — {$record->cliente?->nome}";
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Status' => $record->status?->label(),
            'Modo' => $record->modo?->label(),
        ];
    }
}
