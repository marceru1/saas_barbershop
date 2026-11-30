<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MensagemTipo: string implements HasLabel, HasColor
{
    case Texto  = 'texto';
    case Menu   = 'menu';
    case Imagem = 'imagem';

    public function label(): string
    {
        return match ($this) {
            self::Texto  => 'Texto',
            self::Menu   => 'Menu',
            self::Imagem => 'Imagem',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Texto  => 'gray',
            self::Menu   => 'info',
            self::Imagem => 'warning',
        };
    }
}
