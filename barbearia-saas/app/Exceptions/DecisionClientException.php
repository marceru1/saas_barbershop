<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erro do cliente de decisões (clef/System One): falha de rede, timeout,
 * resposta com erro da API ({ "error": string }) ou resposta malformada
 * (campo ausente, rótulo de opção inesperado, tipo divergente da pergunta).
 *
 * Capturada pela máquina (AgendamentoFlow) para incrementar tentativas_llm
 * e, após MAX_TENTATIVAS_LLM falhas seguidas, degradar para o modo Menu.
 */
class DecisionClientException extends RuntimeException
{
}
