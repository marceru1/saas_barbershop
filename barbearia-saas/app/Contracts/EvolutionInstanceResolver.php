<?php

namespace App\Contracts;

use App\ValueObjects\EvolutionInstance;

/**
 * Resolve qual instância Evolution atende um dado telefone.
 *
 * O registro é injetável: produção usa BarbeariaInstanceResolver
 * (busca a Barbearia do cliente), testes usam um fake com fixture.
 */
interface EvolutionInstanceResolver
{
    /**
     * @param  string  $phone  telefone E.164 (ex.: 5592991234567)
     *
     * @throws \RuntimeException quando não há instância para o telefone
     */
    public function resolve(string $phone): EvolutionInstance;
}
