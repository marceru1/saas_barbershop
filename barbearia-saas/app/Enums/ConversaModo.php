<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ConversaModo: string implements HasLabel, HasColor
{
    case Llm  = 'llm';
    case Menu = 'menu';

    public function label(): string
    {
        return match ($this) {
            self::Llm  => 'LLM',
            self::Menu => 'Menu',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Llm  => 'primary',
            self::Menu => 'gray',
        };
    }
}
