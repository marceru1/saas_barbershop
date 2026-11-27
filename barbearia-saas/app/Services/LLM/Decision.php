<?php

namespace App\Services\LLM;

/**
 * Decisão interpretada do clef para uma Question:
 *
 *  - choice => $valor = rótulo escolhido (string), ex. "1".
 *  - noul   => $valor = bool (probabilidade >= 0.5 vira true).
 *  - score  => $valor = nível inteiro (média ponderada arredondada e
 *              limitada ao range da pergunta).
 */
final class Decision
{
    public function __construct(
        public readonly string $questionId,
        public readonly string|bool|int $valor,
    ) {
    }

    /**
     * Representação simples para gravar em mensagens.llm_response (debug).
     */
    public function toArray(): array
    {
        return ['pergunta' => $this->questionId, 'valor' => $this->valor];
    }
}
