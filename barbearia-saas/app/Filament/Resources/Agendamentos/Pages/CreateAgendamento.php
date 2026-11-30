<?php

namespace App\Filament\Resources\Agendamentos\Pages;

use App\Filament\Resources\Agendamentos\AgendamentoResource;
use App\Filament\Resources\Agendamentos\Schemas\AgendamentoForm;
use App\Models\Agendamento;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAgendamento extends CreateRecord
{
    protected static string $resource = AgendamentoResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /**
     * Extrai os serviços do estado do Repeater e sincroniza o pivot
     * `agendamento_servicos` (incluindo o snapshot `preco_cobrado`).
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var array<int, array<string, mixed>> $servicos */
        $servicos = $data['servicos'] ?? [];
        unset($data['servicos']);

        $record = static::getModel()::create($data);

        AgendamentoForm::syncServicos($record, $servicos);

        return $record;
    }
}
