<?php

namespace App\Enums;

enum AgendamentoOrigem: string
{
    case Whatsapp = 'whatsapp';
    case Admin    = 'admin';
    case Sistema  = 'sistema';

    public function label(): string
    {
        return match ($this) {
            self::Whatsapp => 'WhatsApp',
            self::Admin    => 'Admin',
            self::Sistema  => 'Sistema',
        };
    }
}
