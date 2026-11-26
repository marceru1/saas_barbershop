<?php

namespace App\Filament\Resources\Agendamentos\Pages;

use App\Filament\Resources\Agendamentos\AgendamentoResource;
use App\Filament\Resources\Agendamentos\Schemas\AgendamentoForm;
use App\Models\Servico;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAgendamento extends EditRecord
{
    protected static string $resource = AgendamentoResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /**
     * Hidrata o Repeater de serviços a partir do pivot `agendamento_servicos`.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['servicos'] = $this->getRecord()->servicos
            ->map(fn (Servico $servico): array => [
                'servico_id' => $servico->id,
                'preco_cobrado' => $servico->pivot->preco_cobrado,
            ])
            ->all();

        return $data;
    }

    /**
     * Extrai os serviços do estado do Repeater e sincroniza o pivot
     * `agendamento_servicos` (incluindo o snapshot `preco_cobrado`).
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var array<int, array<string, mixed>> $servicos */
        $servicos = $data['servicos'] ?? [];
        unset($data['servicos']);

        $record->update($data);

        AgendamentoForm::syncServicos($record, $servicos);

        return $record;
    }
}
