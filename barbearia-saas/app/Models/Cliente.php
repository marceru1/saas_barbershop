<?php

namespace App\Models;

use App\Enums\ConversaStatus;
use App\Models\Traits\BelongsToBarbearia;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory, BelongsToBarbearia;

    protected $fillable = [
        'barbearia_id', 'nome', 'telefone', 'email',
        'data_nascimento', 'observacoes', 'total_visitas', 'ultima_visita',
    ];

    protected function casts(): array
    {
        return [
            'data_nascimento' => 'date',
            'ultima_visita'   => 'date',
            'total_visitas'   => 'integer',
        ];
    }

    public function barbearia(): BelongsTo
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    public function conversas(): HasMany
    {
        return $this->hasMany(Conversa::class);
    }

    /**
     * Conversa WhatsApp ativa atual (se existir).
     */
    public function conversaAtiva(): ?Conversa
    {
        return $this->conversas()->where('status', ConversaStatus::Ativa)->latest()->first();
    }

    /**
     * Incrementa visitas ao concluir um agendamento.
     */
    public function registrarVisita(): void
    {
        $this->increment('total_visitas');
        $this->update(['ultima_visita' => now()->toDateString()]);
    }
}
