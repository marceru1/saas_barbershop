<?php

namespace App\ValueObjects;

/**
 * Credenciais de uma instância Evolution associada a uma barbearia.
 */
final readonly class EvolutionInstance
{
    public function __construct(
        public string $instanceId,
        public string $apiKey,
    ) {}
}
