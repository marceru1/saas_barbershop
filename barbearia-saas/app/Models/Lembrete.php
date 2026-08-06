<?php

namespace App\Models;

use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Models\Traits\BelongsToBarbearia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lembrete extends Model
{
    use BelongsToBarbearia;

    protected $fillable = [
        'barbearia_id', 'agendamento_id', 'tipo', 'enviado_em', 'status', 'erro_msg',
    ];

    protected function casts(): array
    {
        return [
            'enviado_em' => 'datetime',
            'tipo'       => LembreteTipo::class,
            'status'     => LembreteStatus::class,
        ];
    }

    public function barbearia(): BelongsTo
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function agendamento(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class);
    }

    public function scopePendentes(Builder $query): Builder
    {
        return $query->where('status', LembreteStatus::Pendente);
    }
}
