<?php

namespace App\Filament\Resources\Barbearias;

use App\Filament\Resources\Barbearias\Pages\CreateBarbearia;
use App\Filament\Resources\Barbearias\Pages\EditBarbearia;
use App\Filament\Resources\Barbearias\Pages\ListBarbearias;
use App\Filament\Resources\Barbearias\Schemas\BarbeariaForm;
use App\Filament\Resources\Barbearias\Tables\BarbeariasTable;
use App\Models\Barbearia;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class BarbeariaResource extends Resource
{
    protected static ?string $model = Barbearia::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Configurações';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Barbearia';

    protected static ?string $pluralModelLabel = 'Barbearias';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return BarbeariaForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BarbeariasTable::configure($table);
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
            'index' => ListBarbearias::route('/'),
            'create' => CreateBarbearia::route('/create'),
            'edit' => EditBarbearia::route('/{record}/edit'),
        ];
    }
}
