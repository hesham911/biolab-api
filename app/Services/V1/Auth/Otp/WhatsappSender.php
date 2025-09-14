<?php

namespace App\Services\V1\Auth\Otp;


use Illuminate\Support\Facades\Http;
class WhatsappSender
{
    public function sendPlain(string $toE164, string $text): void
    {
        $token  = config('auth_otp.whatsapp.token');
        $fromId = config('auth_otp.whatsapp.phone_number_id');

        if (!$token || !$fromId) return;

        Http::withToken($token)
            ->acceptJson()
            ->post("https://graph.facebook.com/v19.0/{$fromId}/messages", [
                "messaging_product" => "whatsapp",
                "to"   => $toE164,
                "type" => "text",
                "text" => ["body" => $text],
            ])->throw();
    }
}