<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum MensagemDirecao: string implements HasLabel, HasColor, HasIcon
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

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Entrada => 'info',
            self::Saida   => 'primary',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Entrada => Heroicon::ArrowDownLeft->value,
            self::Saida   => Heroicon::ArrowUpRight->value,
        };
    }
}
