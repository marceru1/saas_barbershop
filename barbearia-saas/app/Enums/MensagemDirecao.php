<?php

namespace App\Enums;

enum MensagemDirecao: string
{
    case Entrada = 'entrada'; // cliente → bot
    case Saida   = 'saida';   // bot → cliente

    public function label(): string
    {
        return match ($this) {
            self::Entrada => 'Entrada',
            self::Saida   => 'Saída',
        };
    }
}
