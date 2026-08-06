<?php

namespace App\Models;

use App\Enums\DiaSemana;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarbeiroHorario extends Model
{
    protected $table = 'barbeiro_horarios';

    protected $fillable = [
        'barbeiro_id', 'dia_semana', 'hora_inicio', 'hora_fim', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'dia_semana'  => DiaSemana::class,
            'hora_inicio' => 'datetime:H:i',
            'hora_fim'    => 'datetime:H:i',
            'ativo'       => 'boolean',
        ];
    }

    public function barbeiro(): BelongsTo
    {
        return $this->belongsTo(Barbeiro::class);
    }
}
