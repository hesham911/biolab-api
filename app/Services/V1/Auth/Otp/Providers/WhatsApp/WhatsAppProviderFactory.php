<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

class WhatsAppProviderFactory
{
    public static function create(): WhatsAppProviderInterface
    {
        $provider = config('auth_otp.whatsapp.provider', 'sendsnefru');

        return match ($provider) {
            'sendsnefru' => new SendsnefruProvider(),
            'facebook' => new FacebookProvider(),
            default => throw new \InvalidArgumentException("Unsupported WhatsApp provider: {$provider}")
        };
    }
}
