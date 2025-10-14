<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

use App\Services\V1\Auth\Otp\Providers\Sendsnefru\SendsnefruService;
use Illuminate\Support\Facades\Log;

class SendsnefruProvider implements WhatsAppProviderInterface
{
    private SendsnefruService $service;

    public function __construct()
    {
        $this->service = new SendsnefruService();
    }

    public function send(string $toE164, string $text): void
    {
        $ok = $this->service->sendMessage($toE164, $text);
        if (!$ok) {
            Log::error('WA.sendsnefru.send.failed', [
                'to' => $toE164,
            ]);
        }
    }
}
