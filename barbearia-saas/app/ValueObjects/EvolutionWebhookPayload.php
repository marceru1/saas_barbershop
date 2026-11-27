<?php

namespace App\ValueObjects;

use App\Enums\MensagemTipo;

/**
 * Payload do webhook da Evolution API v2 (`event: messages.upsert`).
 *
 * Extração defensiva: só considera válido um messages.upsert com
 * data.key.id/remoteJid e texto reconhecível; qualquer desvio devolve
 * `null` (o job simplesmente ignora).
 */
final readonly class EvolutionWebhookPayload
{
    public function __construct(
        public string $event,
        public ?string $instanceName,
        public string $msgId,
        public string $remoteJid,
        public bool $fromMe,
        public string $text,
        public MensagemTipo $tipo,
        public string $pushName,
        public ?int $messageTimestamp,
        public ?string $participant,
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>|null  $payload  body do webhook (request->json()->all())
     */
    public static function fromArray(?array $payload): ?self
    {
        if (($payload['event'] ?? null) !== 'messages.upsert') {
            return null;
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $key = is_array($data['key'] ?? null) ? $data['key'] : [];
        $message = is_array($data['message'] ?? null) ? $data['message'] : [];

        $msgId = isset($key['id']) && is_string($key['id']) ? trim($key['id']) : '';
        $remoteJid = isset($key['remoteJid']) && is_string($key['remoteJid']) ? trim($key['remoteJid']) : '';

        if ($msgId === '' || $remoteJid === '') {
            return null;
        }

        $text = '';
        $tipo = MensagemTipo::Texto;

        if (isset($message['conversation']) && is_string($message['conversation'])) {
            $text = $message['conversation'];
        } elseif (isset($message['extendedTextMessage']['text']) && is_string($message['extendedTextMessage']['text'])) {
            $text = $message['extendedTextMessage']['text'];
        } elseif (isset($message['imageMessage']['caption']) && is_string($message['imageMessage']['caption'])) {
            $text = $message['imageMessage']['caption'];
            $tipo = MensagemTipo::Imagem;
        }

        return new self(
            event: 'messages.upsert',
            instanceName: is_string($data['instance'] ?? null) ? $data['instance'] : (is_string($payload['instance'] ?? null) ? $payload['instance'] : null),
            msgId: $msgId,
            remoteJid: $remoteJid,
            fromMe: (bool) ($key['fromMe'] ?? false),
            text: trim($text),
            tipo: $tipo,
            pushName: is_string($data['pushName'] ?? null) ? $data['pushName'] : (is_string($payload['pushName'] ?? null) ? $payload['pushName'] : ''),
            messageTimestamp: is_numeric($data['messageTimestamp'] ?? null) ? (int) $data['messageTimestamp'] : null,
            participant: is_string($key['participant'] ?? null) ? $key['participant'] : null,
            raw: $payload,
        );
    }

    /**
     * True quando a mensagem chega de um grupo (bot não atende grupos).
     */
    public function isGroupChat(): bool
    {
        return str_ends_with($this->remoteJid, '@g.us');
    }

    /**
     * Mensagem do cliente que o bot deve processar (não eco do próprio bot).
     */
    public function isFromUser(): bool
    {
        return ! $this->fromMe && ! $this->isGroupChat();
    }

    /**
     * Telefone do remetente em E.164, ex.: "5592991234567@s.whatsapp.net" → "5592991234567".
     */
    public function senderPhone(): string
    {
        if ($this->isGroupChat()) {
            return explode('@', $this->participant ?? $this->remoteJid)[0];
        }

        return explode('@', $this->remoteJid)[0];
    }

    public function hasText(): bool
    {
        return $this->text !== '';
    }
}
