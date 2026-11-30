<?php

namespace App\Filament\Resources\Lembretes\Pages;

use App\Filament\Resources\Lembretes\LembreteResource;
use Filament\Resources\Pages\ViewRecord;

class ViewLembrete extends ViewRecord
{
    protected static string $resource = LembreteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            //
        ];
    }
}
