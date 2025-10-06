<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

use App\Services\V1\Auth\Otp\Providers\Sendsnefru\SendsnefruService;

class SendsnefruProvider implements WhatsAppProviderInterface
{
    private SendsnefruService $service;

    public function __construct()
    {
        $this->service = new SendsnefruService();
    }

    public function send(string $toE164, string $text): void
    {
        $this->service->sendMessage($toE164, $text);
    }
}
