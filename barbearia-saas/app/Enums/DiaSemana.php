<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel as FilamentHasLabel;

/**
 * Dia da semana (valor curto em inglês para legibilidade no banco/JSON).
 *
 * Unifica as duas representações do design original:
 * - `barbearias.dias_funcionamento` (JSON, usava 'mon','tue',...)
 * - `barbeiro_horarios.dia_semana` (usava TINYINT 0-6)
 *
 * Implementa Filament\Support\Contracts\HasLabel para labels pt-BR
 * automáticos em componentes Filament (badges, selects, checkbox lists).
 */
enum DiaSemana: string implements FilamentHasLabel
{
    case Segunda = 'mon';
    case Terca = 'tue';
    case Quarta = 'wed';
    case Quinta = 'thu';
    case Sexta = 'fri';
    case Sabado = 'sat';
    case Domingo = 'sun';

    /**
     * Label curto pt-BR usado pelo Filament (contrato HasLabel).
     */
    public function getLabel(): string
    {
        return match ($this) {
            self::Segunda => 'Segunda',
            self::Terca => 'Terça',
            self::Quarta => 'Quarta',
            self::Quinta => 'Quinta',
            self::Sexta => 'Sexta',
            self::Sabado => 'Sábado',
            self::Domingo => 'Domingo',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Segunda => 'Segunda-feira',
            self::Terca => 'Terça-feira',
            self::Quarta => 'Quarta-feira',
            self::Quinta => 'Quinta-feira',
            self::Sexta => 'Sexta-feira',
            self::Sabado => 'Sábado',
            self::Domingo => 'Domingo',
        };
    }

    /**
     * Índice no formato PHP `date('w')`: 0=domingo, 1=segunda, ..., 6=sábado.
     * Útil para compatibilidade com código que ainda usa o inteiro.
     */
    public function indice(): int
    {
        return match ($this) {
            self::Domingo => 0,
            self::Segunda => 1,
            self::Terca => 2,
            self::Quarta => 3,
            self::Quinta => 4,
            self::Sexta => 5,
            self::Sabado => 6,
        };
    }
}
