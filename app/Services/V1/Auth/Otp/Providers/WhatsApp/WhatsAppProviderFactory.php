<?php

namespace App\Services\V1\Auth\Otp\Providers\WhatsApp;

use Illuminate\Support\Facades\Log;

class WhatsAppProviderFactory
{
    public static function create(): WhatsAppProviderInterface
    {
        $provider = config('auth_otp.whatsapp.provider', 'sendsnefru');

        Log::info('WA.provider.selected', ['provider' => $provider]);

        return match ($provider) {
            'sendsnefru' => new SendsnefruProvider(),
            'facebook' => new FacebookProvider(),
            default => throw new \InvalidArgumentException("Unsupported WhatsApp provider: {$provider}")
        };
    }
}
