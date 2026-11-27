<?php

namespace App\Evolution;

use Saloon\Http\Connector;

/**
 * Connector da Evolution API v2.
 *
 * URL por request: POST {base_url}/message/sendText/{instanceId}
 * (header `apikey` vai em cada request — é a key da instância da barbearia).
 */
final class EvolutionConnector extends Connector
{
    public function __construct(
        private readonly ?string $baseUrl = null,
    ) {}

    public function resolveBaseUrl(): string
    {
        return rtrim($this->baseUrl ?? (string) config('whatsapp.evolution.base_url', 'http://localhost:8081'), '/');
    }

    protected function defaultHeaders(): array
    {
        return [
            'Accept' => 'application/json',
        ];
    }

    protected function defaultConfig(): array
    {
        return [
            'timeout' => (int) config('whatsapp.evolution.timeout', 15),
        ];
    }
}
