<?php

namespace App\Services\V1\Auth\Otp\Providers\Sendsnefru;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendsnefruService
{
    private string $baseUrl = 'https://wa.sendsnefru.xyz/api';

    private string $appKey;
    private string $authKey;
    private bool $sandbox;

    public function __construct()
    {
        $this->appKey = config('services.sendsnefru.app_key');
        $this->authKey = config('services.sendsnefru.auth_key');
        $this->sandbox = config('services.sendsnefru.sandbox', false);
    }

    public function sendMessage(string $to, string $message): bool
    {
        try {
            $response = Http::asForm()->post($this->baseUrl . '/create-message', [
                'appkey' => $this->appKey,
                'authkey' => $this->authKey,
                'to' => $to,
                'message' => $message,
                'sandbox' => $this->sandbox ? 'true' : 'false'
            ]);

            if ($response->successful()) {
                Log::info('Sendsnefru message sent successfully', [
                    'to' => $to,
                    'response' => $response->json()
                ]);
                return true;
            }

            Log::error('Failed to send Sendsnefru message', [
                'to' => $to,
                'error' => $response->json(),
                'status' => $response->status(),
                'body' => $response->body(),
                'headers' => $response->headers()
            ]);
            return false;

        } catch (\Exception $e) {
            Log::error('Error sending Sendsnefru message', [
                'to' => $to,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'config' => [
                    'app_key' => config('services.sendsnefru.app_key'),
                    'sandbox' => config('services.sendsnefru.sandbox'),
                    'provider' => config('auth_otp.whatsapp.provider'),
                    'region' => config('auth_otp.whatsapp.default_region')
                ]
            ]);
            return false;
        }
    }
}
