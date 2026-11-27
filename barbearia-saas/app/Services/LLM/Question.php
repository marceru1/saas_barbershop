<?php

namespace App\Services\LLM;

/**
 * Pergunta tipada enviada ao clef (System One API).
 *
 * Campos (nomes do domínio do bot; mapeamento para a API fica no
 * DecisionClient::montarQuestions):
 *
 *  - $id     : nome da pergunta no payload/response. Restrição da API:
 *              1..100 chars de [A-Za-z0-9_.-] (validado estrito antes de enviar).
 *  - $tipo   : choice | noul | score.
 *  - $label  : texto da pergunta -> vira `instructions` na API (pt-BR; o clef
 *              julga o `state` contra esse enunciado).
 *  - $opcoes : choice => mapa RÓTULO => descrição (2..255; o clef responde
 *              com o rótulo — ex. "1", "2" — e o mapeamento rótulo => entidade
 *              é feito pelo AgendamentoFlow, determinístico e idempotente).
 *              noul  => mapa opcional ["true" => desc, "false" => desc].
 *  - $range  : score => lista de níveis (2..10), índice 0 = nível mais baixo.
 */
final class Question
{
    /**
     * @param  array<string, string|null>  $opcoes
     * @param  list<string>  $range
     */
    public function __construct(
        public readonly string $id,
        public readonly TipoPergunta $tipo,
        public readonly string $label,
        public readonly array $opcoes = [],
        public readonly array $range = [],
    ) {
    }
}
