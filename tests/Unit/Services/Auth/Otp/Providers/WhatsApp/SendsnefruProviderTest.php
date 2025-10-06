<?php

namespace Tests\Unit\Services\Auth\Otp\Providers\WhatsApp;

use App\Services\V1\Auth\Otp\Providers\Sendsnefru\SendsnefruService;
use App\Services\V1\Auth\Otp\Providers\WhatsApp\SendsnefruProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendsnefruProviderTest extends TestCase
{
    use RefreshDatabase;

    private SendsnefruProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Set up test configuration
        config([
            'services.sendsnefru.app_key' => 'test-app-key',
            'services.sendsnefru.auth_key' => 'test-auth-key',
            'services.sendsnefru.sandbox' => true,
        ]);

        $this->provider = new SendsnefruProvider();
    }

    public function test_sends_message_successfully()
    {
        Http::fake([
            'wa.sendsnefru.xyz/api/create-message' => Http::response([
                'success' => true,
                'message' => 'Message sent successfully'
            ], 200)
        ]);

        $this->provider->send('+201234567890', 'Test message');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa.sendsnefru.xyz/api/create-message' &&
                   $request['appkey'] === 'test-app-key' &&
                   $request['authkey'] === 'test-auth-key' &&
                   $request['to'] === '+201234567890' &&
                   $request['message'] === 'Test message' &&
                   $request['sandbox'] === 'true';
        });
    }

    public function test_handles_api_error()
    {
        Http::fake([
            'wa.sendsnefru.xyz/api/create-message' => Http::response([
                'error' => 'Invalid credentials'
            ], 400)
        ]);

        // Should not throw exception
        $this->provider->send('+201234567890', 'Test message');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa.sendsnefru.xyz/api/create-message';
        });
    }

    public function test_handles_network_error()
    {
        Http::fake([
            'wa.sendsnefru.xyz/api/create-message' => Http::response([], 500)
        ]);

        // Should not throw exception
        $this->provider->send('+201234567890', 'Test message');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa.sendsnefru.xyz/api/create-message';
        });
    }
}
