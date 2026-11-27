<?php

namespace App\Evolution\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

final class SendTextRequest extends Request
{
    protected Method $method = Method::POST;

    public function __construct(
        private readonly string $instanceId,
        private readonly string $number,
        private readonly string $text,
        private readonly string $apiKey,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/message/sendText/{$this->instanceId}";
    }

    protected function defaultHeaders(): array
    {
        return [
            'apikey' => $this->apiKey,
        ];
    }

    protected function defaultBody(): array
    {
        return [
            'number' => $this->number,
            'text'   => $this->text,
        ];
    }

    /**
     * Payload que será enviado (útil em assertions de teste com MockClient).
     *
     * @return array{number: string, text: string}
     */
    public function payload(): array
    {
        return [
            'number' => $this->number,
            'text'   => $this->text,
        ];
    }
}
