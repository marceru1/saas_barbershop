<?php

namespace App\Services\WhatsApp;

use App\Contracts\EvolutionInstanceResolver;
use App\Contracts\WhatsAppSender;
use App\Evolution\EvolutionConnector;
use App\Evolution\Requests\SendTextRequest;
use RuntimeException;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;

/**
 * Driver de produção: enfileira o texto numa instância Evolution v2.
 *
 * A instância (id + apikey) é resolvida por um EvolutionInstanceResolver
 * injetável — produção usa BarbeariaInstanceResolver; testes injetam
 * um fake com fixture e um MockClient no connector.
 */
final class EvolutionSender implements WhatsAppSender
{
    private ?EvolutionConnector $connectorOverride;

    public function __construct(
        private readonly EvolutionInstanceResolver $resolver,
        ?EvolutionConnector $connector = null,
    ) {
        $this->connectorOverride = $connector;
    }

    /**
     * @throws FatalRequestException
     * @throws RequestException
     * @throws RuntimeException quando a instância não pode ser resolvida
     */
    public function send(string $phone, string $text): void
    {
        $instance = $this->resolver->resolve($phone);

        $request = new SendTextRequest(
            instanceId: $instance->instanceId,
            number: $phone,
            text: $text,
            apiKey: $instance->apiKey,
        );

        /** @var \Saloon\Http\Response $response */
        $response = $this->connector()->send($request);

        if ($response->failed()) {
            throw new RequestException($response);
        }
    }

    private function connector(): EvolutionConnector
    {
        return $this->connectorOverride ??= new EvolutionConnector();
    }
}
