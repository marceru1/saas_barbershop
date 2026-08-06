<?php

namespace App\Enums;

enum ConversaStatus: string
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
}
