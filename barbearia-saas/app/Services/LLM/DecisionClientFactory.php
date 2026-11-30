<?php

namespace App\Services\LLM;

/**
 * Resolve o driver de decisões a partir da config (ollama.driver) no momento
 * do uso. Existe porque o container não pode receber um binding de interface
 * sem provider (fora do escopo deste agent): o AgendamentoFlow injeta esta
 * factory concreta, e os TESTES substituem a factory pelo container para
 * entregar uma FakeDecisionClient com decisões scriptadas.
 */
class DecisionClientFactory
{
    public function criar(): DecisionClient|FakeDecisionClient
    {
        if (config('ollama.driver') === 'fake') {
            return app(FakeDecisionClient::class);
        }

        return app(DecisionClient::class);
    }
}
