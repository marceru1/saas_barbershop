<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AgendamentoOrigem: string implements HasLabel, HasColor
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

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Whatsapp => 'success',
            self::Admin    => 'info',
            self::Sistema  => 'gray',
        };
    }
}
