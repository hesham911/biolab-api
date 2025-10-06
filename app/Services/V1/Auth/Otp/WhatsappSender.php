<?php

namespace App\Services\V1\Auth\Otp;

use App\Services\V1\Auth\Otp\Providers\WhatsApp\WhatsAppProviderFactory;

class WhatsappSender
{
    public function sendPlain(string $toE164, string $text): void
    {
        $provider = WhatsAppProviderFactory::create();
        $provider->send($toE164, $text);
    }
}