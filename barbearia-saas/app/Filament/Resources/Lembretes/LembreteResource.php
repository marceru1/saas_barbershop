<?php

namespace App\Filament\Resources\Lembretes;

use App\Filament\Resources\Lembretes\Pages\ListLembretes;
use App\Filament\Resources\Lembretes\Pages\ViewLembrete;
use App\Filament\Resources\Lembretes\Schemas\LembreteForm;
use App\Filament\Resources\Lembretes\Schemas\LembreteInfolist;
use App\Filament\Resources\Lembretes\Tables\LembretesTable;
use App\Models\Lembrete;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resource somente leitura: os lembretes são gerados por agendamento
 * (jobs / eventos do bot), nunca editados no painel.
 */
class LembreteResource extends Resource
{
    protected static ?string $model = Lembrete::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBell;

    protected static ?string $navigationLabel = 'Lembretes';

    protected static ?string $modelLabel = 'lembrete';

    protected static ?string $pluralModelLabel = 'lembretes';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['agendamento.cliente']);
    }

    public static function form(Schema $schema): Schema
    {
        return LembreteForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return LembreteInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LembretesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLembretes::route('/'),
            'view' => ViewLembrete::route('/{record}'),
        ];
    }
}
