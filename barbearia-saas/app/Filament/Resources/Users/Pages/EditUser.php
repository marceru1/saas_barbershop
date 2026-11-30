<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Silber\Bouncer\BouncerFacade as Bouncer;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * Remove `roles` do mass-assignment e sincroniza as funções via Bouncer.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $roles = array_values((array) ($data['roles'] ?? []));
        unset($data['roles']);

        $record->update($data);

        // Sincroniza: remove o que sobrou e garante o que foi marcado.
        // Bouncer::getRoles() já devolve names (strings) das roles atuais.
        Bouncer::retract($record->getRoles()->all())->from($record);

        foreach ($roles as $role) {
            Bouncer::assign($role)->to($record);
        }

        return $record;
    }
}
