<?php

namespace App\Filament\Resources\Barbeiros;

use App\Filament\Resources\Barbeiros\Pages\CreateBarbeiro;
use App\Filament\Resources\Barbeiros\Pages\EditBarbeiro;
use App\Filament\Resources\Barbeiros\Pages\ListBarbeiros;
use App\Filament\Resources\Barbeiros\RelationManagers\BarbeiroHorarios;
use App\Filament\Resources\Barbeiros\Schemas\BarbeiroForm;
use App\Filament\Resources\Barbeiros\Tables\BarbeirosTable;
use App\Models\Barbeiro;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class BarbeiroResource extends Resource
{
    protected static ?string $model = Barbeiro::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Pessoas';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Barbeiro';

    protected static ?string $pluralModelLabel = 'Barbeiros';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return BarbeiroForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BarbeirosTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            BarbeiroHorarios::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBarbeiros::route('/'),
            'create' => CreateBarbeiro::route('/create'),
            'edit' => EditBarbeiro::route('/{record}/edit'),
        ];
    }
}
