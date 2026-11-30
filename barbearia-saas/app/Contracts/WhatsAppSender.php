<?php

namespace App\Contracts;

/**
 * Porta de saída de mensagens WhatsApp (bot → cliente, lembretes).
 *
 * Consumida por: fluxo bot (respostas) e Jobs\EnviarLembreteJob.
 * Implementações: LogSender (dev), EvolutionSender (Evolution API v2).
 */
interface WhatsAppSender
{
    /**
     * @param  string  $phone  telefone em E.164 com DDI, ex.: 5592991234567
     * @param  string  $text   conteúdo textual da mensagem
     *
     * @throws \Saloon\Exceptions\Request\RequestException em falha HTTP (driver evolution)
     * @throws \RuntimeException quando o driver não resolve a instância
     */
    public function send(string $phone, string $text): void;
}
