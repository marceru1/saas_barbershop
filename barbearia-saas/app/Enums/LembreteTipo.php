<?php

namespace App\Enums;

enum LembreteTipo: string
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
}
