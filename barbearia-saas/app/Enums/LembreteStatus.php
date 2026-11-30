<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LembreteStatus: string implements HasLabel, HasColor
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

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendente => 'warning',
            self::Enviado  => 'success',
            self::Erro     => 'danger',
        };
    }
}
