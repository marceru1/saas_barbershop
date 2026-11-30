<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Silber\Bouncer\BouncerFacade as Bouncer;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * Remove `roles` do mass-assignment e atribui as funções via Bouncer.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $roles = $data['roles'] ?? [];
        unset($data['roles']);

        $record = static::getModel()::create($data);

        foreach ((array) $roles as $role) {
            Bouncer::assign($role)->to($record);
        }

        return $record;
    }
}
