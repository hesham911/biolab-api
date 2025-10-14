<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

use Illuminate\Support\Facades\Log;

class WhatsAppProviderFactory
{
    public static function create(): WhatsAppProviderInterface
    {
        $provider = config('auth_otp.whatsapp.provider', 'sendsnefru');

        // Keep only error-level logs elsewhere; selection here is fine to omit

        return match ($provider) {
            'sendsnefru' => new SendsnefruProvider(),
            'facebook' => new FacebookProvider(),
            default => throw new \InvalidArgumentException("Unsupported WhatsApp provider: {$provider}")
        };
    }
}
