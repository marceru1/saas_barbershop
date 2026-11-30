<?php

namespace App\Filament\Resources\Barbearias\Pages;

use App\Filament\Resources\Barbearias\BarbeariaResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBarbearia extends EditRecord
{
    protected static string $resource = BarbeariaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
