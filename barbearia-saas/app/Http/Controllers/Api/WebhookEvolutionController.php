<?php

namespace App\Http\Controllers\Api;

use App\Jobs\ProcessarWebhookEvolutionJob;
use App\Models\Barbearia;
use App\ValueObjects\EvolutionWebhookPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook público da Evolution ({instanceId} na URL identifica a barbearia).
 *
 * Responde 200 rápido e enfileira o processamento. Autenticação: header
 * `apikey` precisa bater com a `evolution_instance_key` (descriptografada)
 * da barbearia dona da instância.
 */
final class WebhookEvolutionController
{
    public function __invoke(Request $request, string $instanceId): JsonResponse
    {
        $barbearia = Barbearia::query()
            ->where('evolution_instance_id', $instanceId)
            ->first();

        if ($barbearia === null) {
            return response()->json(['message' => 'Instância não encontrada.'], 404);
        }

        $apiKey = $request->header('apikey', '');
        $expectedKey = (string) $barbearia->evolution_instance_key;

        if ($apiKey === null
            || $apiKey === ''
            || ! hash_equals($expectedKey, $apiKey)) {
            return response()->json(['message' => 'Apikey inválida.'], 401);
        }

        // Payload desconhecido/outro evento: 200 sem fila (ack, webhook é at-most-once).
        $payload = EvolutionWebhookPayload::fromArray($request->json()->all());

        if ($payload !== null) {
            ProcessarWebhookEvolutionJob::dispatch(
                barbeariaId: $barbearia->id,
                payload: $payload,
            );
        }

        return response()->json(['received' => true]);
    }
}
