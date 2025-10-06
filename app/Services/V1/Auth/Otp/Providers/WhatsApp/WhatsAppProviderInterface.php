<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

interface WhatsAppProviderInterface
{
    /**
     * Send a WhatsApp message
     *
     * @param string $toE164 Phone number in E.164 format
     * @param string $text Message text
     */
    public function send(string $toE164, string $text): void;
}
