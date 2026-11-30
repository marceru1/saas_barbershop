<?php

namespace App\Models;

use App\Enums\DiaSemana;
use App\Models\Traits\BelongsToBarbearia;
use Database\Factories\BarbeiroFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Barbeiro extends Model
{
    /** @use HasFactory<BarbeiroFactory> */
    use HasFactory, BelongsToBarbearia;

    protected $fillable = [
        'barbearia_id', 'user_id', 'nome', 'telefone', 'email',
        'foto_path', 'especialidades', 'comissao_percentual', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'especialidades'      => 'array',
            'comissao_percentual' => 'decimal:2',
            'ativo'               => 'boolean',
        ];
    }

    public function barbearia(): BelongsTo
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function horarios(): HasMany
    {
        return $this->hasMany(BarbeiroHorario::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    public function scopeAtivo(Builder $query): Builder
    {
        return $query->where('ativo', true);
    }

    /**
     * Retorna o horário de trabalho de um dia da semana (ou null).
     */
    public function horarioDia(DiaSemana $dia): ?BarbeiroHorario
    {
        return $this->horarios->firstWhere('dia_semana', $dia);
    }
}
