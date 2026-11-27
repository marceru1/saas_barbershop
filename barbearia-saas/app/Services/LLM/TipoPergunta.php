<?php

namespace App\Services\LLM;

/**
 * Tipos de pergunta da API System One (clef):
 *
 * - Choice: clef escolhe um rótulo entre 2..255 opções (criteria = mapa
 *   rótulo => descrição). É o tipo usado para menus numerados (1..n).
 * - Noul:   sim/não; resposta é a probabilidade de "true" (0..1).
 * - Score:  níveis ordenados (criteria = lista 2..10, índice 0 = pior nível);
 *   resposta é a média ponderada dos índices.
 */
enum TipoPergunta: string
{
    case Choice = 'choice';
    case Noul   = 'noul';
    case Score  = 'score';
}
