<?php

namespace App\Enums;

enum LembreteStatus: string
{
    case Pendente = 'pendente';
    case Enviado  = 'enviado';
    case Erro     = 'erro';

    public function label(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Enviado  => 'Enviado',
            self::Erro     => 'Erro',
        };
    }
}
