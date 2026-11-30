<?php

namespace App\Models;

use App\Models\Traits\BelongsToBarbearia;
use Database\Factories\BarbeariaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Barbearia extends Model
{
    /** @use HasFactory<BarbeariaFactory> */
    use HasFactory;
    protected $fillable = [
        'nome', 'slug', 'telefone', 'endereco',
        'evolution_instance_id', 'evolution_instance_key',
        'horario_abertura', 'horario_fechamento',
        'dias_funcionamento', 'intervalo_agendamento', 'ativa',
    ];

    protected function casts(): array
    {
        return [
            'dias_funcionamento'    => 'array',
            'horario_abertura'      => 'datetime:H:i',
            'horario_fechamento'    => 'datetime:H:i',
            'intervalo_agendamento' => 'integer',
            'ativa'                 => 'boolean',
            'evolution_instance_key' => 'encrypted', // criptografado em repouso
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function barbeiros(): HasMany
    {
        return $this->hasMany(Barbeiro::class);
    }

    public function servicos(): HasMany
    {
        return $this->hasMany(Servico::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    public function scopeAtiva(Builder $query): Builder
    {
        return $query->where('ativa', true);
    }
}
