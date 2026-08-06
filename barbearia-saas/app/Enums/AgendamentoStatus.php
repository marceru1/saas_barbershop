<?php

namespace App\Enums;

enum AgendamentoStatus: string
{
    case Pendente    = 'pendente';
    case Confirmado  = 'confirmado';
    case EmAndamento = 'em_andamento';
    case Concluido   = 'concluido';
    case Cancelado   = 'cancelado';
    case NoShow      = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Pendente    => 'Pendente',
            self::Confirmado  => 'Confirmado',
            self::EmAndamento => 'Em andamento',
            self::Concluido   => 'Concluído',
            self::Cancelado   => 'Cancelado',
            self::NoShow      => 'No show',
        };
    }
}
