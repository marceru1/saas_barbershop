<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MensagemProcessadoPor: string implements HasLabel, HasColor
{
    case Llm     = 'llm';
    case Menu    = 'menu';
    case Admin   = 'admin';
    case Sistema = 'sistema';

    public function label(): string
    {
        return match ($this) {
            self::Llm     => 'LLM',
            self::Menu    => 'Menu',
            self::Admin   => 'Admin',
            self::Sistema => 'Sistema',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Llm     => 'info',
            self::Menu    => 'gray',
            self::Admin   => 'warning',
            self::Sistema => 'gray',
        };
    }
}
