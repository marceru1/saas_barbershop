<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ConversaStatus: string implements HasLabel, HasColor
{
    case Ativa      = 'ativa';
    case Concluida  = 'concluida';
    case Abandonada = 'abandonada';

    public function label(): string
    {
        return match ($this) {
            self::Ativa      => 'Ativa',
            self::Concluida  => 'Concluída',
            self::Abandonada => 'Abandonada',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ativa      => 'success',
            self::Concluida  => 'info',
            self::Abandonada => 'gray',
        };
    }
}
