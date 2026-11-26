<?php

namespace App\Filament\Resources\Conversas\Pages;

use App\Filament\Resources\Conversas\ConversaResource;
use Filament\Resources\Pages\ListRecords;

class ListConversas extends ListRecords
{
    protected static string $resource = ConversaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            //
        ];
    }
}
