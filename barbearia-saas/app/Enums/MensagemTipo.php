<?php

namespace App\Enums;

enum MensagemTipo: string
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
}
