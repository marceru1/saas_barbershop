<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AgendamentoStatus: string implements HasLabel, HasColor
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

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendente    => 'warning',
            self::Confirmado  => 'info',
            self::EmAndamento => 'primary',
            self::Concluido   => 'success',
            self::Cancelado   => 'danger',
            self::NoShow      => 'gray',
        };
    }
}
