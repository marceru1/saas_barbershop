<?php

namespace App\Models;

use App\Enums\MensagemDirecao;
use App\Enums\MensagemProcessadoPor;
use App\Enums\MensagemTipo;
use App\Models\Traits\BelongsToBarbearia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mensagem extends Model
{
    use BelongsToBarbearia;

    /**
     * Só existe created_at nesta tabela. `UPDATED_AT = null` faz o Eloquent
     * preencher created_at automaticamente e pular updated_at.
     */
    public const UPDATED_AT = null;

    /**
     * Pluralização em português ("mensagens"); o padrão inglês geraria "mensagems".
     */
    protected $table = 'mensagens';

    protected $fillable = [
        'barbearia_id', 'conversa_id', 'direcao', 'conteudo', 'tipo',
        'processado_por', 'llm_response', 'whatsapp_msg_id',
    ];

    protected function casts(): array
    {
        return [
            'llm_response'   => 'array',
            'created_at'     => 'datetime',
            'direcao'        => MensagemDirecao::class,
            'tipo'           => MensagemTipo::class,
            'processado_por' => MensagemProcessadoPor::class,
        ];
    }

    public function barbearia(): BelongsTo
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function conversa(): BelongsTo
    {
        return $this->belongsTo(Conversa::class);
    }
}
