<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppSender;
use Illuminate\Support\Facades\Log;

/**
 * Driver de desenvolvimento: registra o envio no canal de log default.
 * Ativado com WHATSAPP_SENDER=log (default em config/whatsapp.php).
 */
final class LogSender implements WhatsAppSender
{
    public function send(string $phone, string $text): void
    {
        Log::notice("WhatsApp para {$phone}: {$text}", [
            'phone' => $phone,
            'text'  => $text,
        ]);
    }
}
