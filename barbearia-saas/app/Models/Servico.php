<?php

namespace App\Models;

use App\Models\Traits\BelongsToBarbearia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Servico extends Model
{
    use BelongsToBarbearia;

    protected $fillable = [
        'barbearia_id', 'nome', 'descricao', 'preco',
        'duracao_minutos', 'categoria', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'preco'           => 'decimal:2',
            'duracao_minutos' => 'integer',
            'ativo'           => 'boolean',
        ];
    }

    public function barbearia(): BelongsTo
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function agendamentos(): BelongsToMany
    {
        return $this->belongsToMany(Agendamento::class, 'agendamento_servicos')
            ->withPivot('preco_cobrado')
            ->withTimestamps();
    }

    public function scopeAtivo(Builder $query): Builder
    {
        return $query->where('ativo', true);
    }
}
