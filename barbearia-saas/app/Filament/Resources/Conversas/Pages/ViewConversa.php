<?php

namespace App\Filament\Resources\Conversas\Pages;

use App\Filament\Resources\Conversas\ConversaResource;
use Filament\Resources\Pages\ViewRecord;

class ViewConversa extends ViewRecord
{
    protected static string $resource = ConversaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            //
        ];
    }
}
