<?php

namespace App\Models;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Models\Traits\BelongsToBarbearia;
use Database\Factories\AgendamentoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agendamento extends Model
{
    /** @use HasFactory<AgendamentoFactory> */
    use HasFactory, BelongsToBarbearia;

    protected $fillable = [
        'barbearia_id', 'cliente_id', 'barbeiro_id',
        'data', 'horario_inicio', 'horario_fim',
        'status', 'origem', 'observacoes', 'cancelamento_motivo',
    ];

    protected function casts(): array
    {
        return [
            'data'           => 'date',
            'horario_inicio' => 'datetime:H:i',
            'horario_fim'    => 'datetime:H:i',
            'status'         => AgendamentoStatus::class,
            'origem'         => AgendamentoOrigem::class,
        ];
    }

    public function barbearia(): BelongsTo
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function barbeiro(): BelongsTo
    {
        return $this->belongsTo(Barbeiro::class);
    }

    public function lembretes(): HasMany
    {
        return $this->hasMany(Lembrete::class);
    }

    public function servicos(): BelongsToMany
    {
        return $this->belongsToMany(Servico::class, 'agendamento_servicos')
            ->withPivot('preco_cobrado')
            ->withTimestamps();
    }

    /**
     * Total do agendamento somando os preços cobrados dos serviços.
     */
    public function totalServicos(): float
    {
        return (float) $this->servicos->sum('pivot.preco_cobrado');
    }

    public function scopeHoje(Builder $query): Builder
    {
        return $query->whereDate('data', today());
    }

    public function scopePorData(Builder $query, string $data): Builder
    {
        return $query->whereDate('data', $data);
    }

    public function scopeAtivos(Builder $query): Builder
    {
        return $query->whereIn('status', [
            AgendamentoStatus::Pendente,
            AgendamentoStatus::Confirmado,
            AgendamentoStatus::EmAndamento,
        ]);
    }
}
