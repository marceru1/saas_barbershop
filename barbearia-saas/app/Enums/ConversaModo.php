<?php

namespace App\Enums;

enum ConversaModo: string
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
}
