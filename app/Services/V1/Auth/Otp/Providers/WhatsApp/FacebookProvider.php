<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FacebookProvider implements WhatsAppProviderInterface
{
    public function send(string $toE164, string $text): void
    {
        $token = config('auth_otp.whatsapp.token');
        $fromId = config('auth_otp.whatsapp.phone_number_id');

        if (!$token || !$fromId) {
            Log::error('Facebook WhatsApp API credentials not configured');
            return;
        }

        try {
            Http::withToken($token)
                ->acceptJson()
                ->post("https://graph.facebook.com/v19.0/{$fromId}/messages", [
                    "messaging_product" => "whatsapp",
                    "to" => $toE164,
                    "type" => "text",
                    "text" => ["body" => $text],
                ])->throw();
        } catch (\Exception $e) {
            Log::error('Failed to send WhatsApp message via Facebook API', [
                'error' => $e->getMessage(),
                'to' => $toE164
            ]);
        }
    }
}
