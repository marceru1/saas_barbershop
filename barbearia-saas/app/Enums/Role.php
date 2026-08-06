<?php

namespace App\Enums;

/**
 * Roles do Bouncer. Usado para tipar o `Bouncer::assign()`:
 *
 *     Bouncer::assign(Role::Admin)->to($user);
 */
enum Role: string
{
    case Admin    = 'admin';
    case Barbeiro = 'barbeiro';

    public function label(): string
    {
        return match ($this) {
            self::Admin    => 'Admin',
            self::Barbeiro => 'Barbeiro',
        };
    }
}
