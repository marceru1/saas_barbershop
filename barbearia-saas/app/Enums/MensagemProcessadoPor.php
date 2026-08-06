<?php

namespace App\Enums;

enum MensagemProcessadoPor: string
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
}
