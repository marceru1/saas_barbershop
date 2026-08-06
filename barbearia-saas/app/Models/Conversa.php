<?php

namespace App\Models;

use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use App\Models\Traits\BelongsToBarbearia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversa extends Model
{
    use BelongsToBarbearia;

    public const MAX_TENTATIVAS_LLM = 2; // após isso, cai para menu

    protected $fillable = [
        'barbearia_id', 'cliente_id', 'agendamento_id',
        'status', 'canal', 'contexto', 'tentativas_llm', 'modo',
    ];

    protected function casts(): array
    {
        return [
            'contexto'       => 'array',
            'tentativas_llm' => 'integer',
            'status'         => ConversaStatus::class,
            'modo'           => ConversaModo::class,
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

    public function agendamento(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class);
    }

    public function mensagens(): HasMany
    {
        return $this->hasMany(Mensagem::class);
    }

    /**
     * Verifica se a conversa deve cair para o menu (fallback do LLM).
     */
    public function deveUsarMenu(): bool
    {
        return $this->tentativas_llm >= self::MAX_TENTATIVAS_LLM
            || $this->modo === ConversaModo::Menu;
    }

    public function scopeAtiva(Builder $query): Builder
    {
        return $query->where('status', ConversaStatus::Ativa);
    }
}
