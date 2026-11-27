<?php

namespace App\Services\WhatsApp;

use App\Contracts\EvolutionInstanceResolver;
use App\Models\Cliente;
use App\ValueObjects\EvolutionInstance;
use RuntimeException;

/**
 * Resolução padrão de instância: telefone → Cliente → Barbearia → credenciais
 * Evolution (a `evolution_instance_key` vem descriptografada pelo cast).
 */
final class BarbeariaInstanceResolver implements EvolutionInstanceResolver
{
    public function resolve(string $phone): EvolutionInstance
    {
        $cliente = Cliente::query()
            ->where('telefone', $phone)
            ->with('barbearia')
            ->first();

        $barbearia = $cliente?->barbearia;

        if ($barbearia === null
            || blank($barbearia->evolution_instance_id)
            || blank($barbearia->evolution_instance_key)) {
            throw new RuntimeException("Nenhuma instância Evolution resolvível para o telefone {$phone}.");
        }

        return new EvolutionInstance(
            instanceId: (string) $barbearia->evolution_instance_id,
            apiKey: (string) $barbearia->evolution_instance_key,
        );
    }
}
