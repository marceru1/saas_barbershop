<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LembreteTipo: string implements HasLabel, HasColor
{
    case VinteQuatroHoras = '24h';
    case UmaHora          = '1h';
    case Confirmacao      = 'confirmacao';
    case Cancelamento     = 'cancelamento';

    public function label(): string
    {
        return match ($this) {
            self::VinteQuatroHoras => '24h antes',
            self::UmaHora          => '1h antes',
            self::Confirmacao      => 'Confirmação',
            self::Cancelamento     => 'Cancelamento',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::VinteQuatroHoras => 'info',
            self::UmaHora          => 'warning',
            self::Confirmacao      => 'primary',
            self::Cancelamento     => 'danger',
        };
    }
}
