<?php

namespace App\Filament\Resources\Barbearias\Pages;

use App\Filament\Resources\Barbearias\BarbeariaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBarbearias extends ListRecords
{
    protected static string $resource = BarbeariaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
