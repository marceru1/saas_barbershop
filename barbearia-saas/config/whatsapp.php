<?php

return [

    /*
    |------------------------------------------------------------------
    | Driver de envio WhatsApp
    |------------------------------------------------------------------
    | 'log'       → App\Services\WhatsApp\LogSender (grava no log; default/desenv)
    | 'evolution' → App\Services\WhatsApp\EvolutionSender (Evolution API v2)
    */
    'sender' => env('WHATSAPP_SENDER', 'log'),

    'evolution' => [
        // URL da instância Evolution API v2 (ex.: http://evolution:8081)
        'base_url' => env('EVOLUTION_BASE_URL', 'http://localhost:8081'),

        // Timeout (segundos) das chamadas HTTP para a Evolution
        'timeout' => (int) env('EVOLUTION_TIMEOUT', 15),
    ],

];
