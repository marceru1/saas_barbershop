<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ollama Cloud — modelo de decisões "clef" (System One API)
    |--------------------------------------------------------------------------
    |
    | O bot guiado do WhatsApp NÃO usa chat livre: ele envia um `state`
    | (texto da conversa) + perguntas tipadas (choice/noul/score) para o
    | endpoint System One da Ollama e recebe decisões estruturadas.
    |
    | Contrato fixado (docs.ollama.com/api/systemone + ollama.com/library/clef):
    |   POST {base_url}/v1/systemone
    |   Authorization: Bearer {api_key}   (só Ollama Cloud; local ignora)
    |   { "model": string, "state": string, "questions": { id: { type,
    |       instructions, criteria } }, "keep_alive" (opcional; só local) }
    |
    | Response: { "model": string, "answers": { id: {...} }, "usage": {...} }
    |           Erros: { "error": string } com 400/401/402/404/413/500.
    |
    | `keep_alive` NÃO é enviado: é válido apenas em servidor local (a
    | documentação indica que o Ollama Cloud o ignora).
    */

    // https://ollama.com (cloud, precisa OLLAMA_API_KEY) ou http://localhost:11434
    'base_url' => env('OLLAMA_BASE_URL', 'https://ollama.com'),

    // Token do ollama.com (Bearer). Em dev sem chave, use OLLAMA_DRIVER=fake.
    'api_key' => env('OLLAMA_API_KEY'),

    // No ollama.com direto o modelo é "clef"; via Ollama local logado é "clef:cloud".
    'model' => env('OLLAMA_MODEL', 'clef:cloud'),

    /*
    | Driver de decisões:
    |  - "real": HTTP contra {base_url}/v1/systemone (produção).
    |  - "fake": FakeDecisionClient — decisões determinísticas sem rede/chave,
    |            ideal para dev e para rodar o simulador E2E sem API key.
    */
    'driver' => env('OLLAMA_DRIVER', 'real'),

    // Timeout (segundos) do POST único por turno.
    'timeout' => env('OLLAMA_TIMEOUT', 20),
];
