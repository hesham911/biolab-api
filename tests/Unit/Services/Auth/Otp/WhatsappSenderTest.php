<?php

namespace Tests\Unit\Services\Auth\Otp;

use App\Services\V1\Auth\Otp\Providers\WhatsApp\WhatsAppProviderFactory;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsappSenderTest extends TestCase
{
    use RefreshDatabase;

    private WhatsappSender $sender;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->sender = new WhatsappSender();
    }

    public function test_sends_message_via_sendsnefru()
    {
        config([
            'auth_otp.whatsapp.provider' => 'sendsnefru',
            'services.sendsnefru.app_key' => 'test-app-key',
            'services.sendsnefru.auth_key' => 'test-auth-key',
            'services.sendsnefru.sandbox' => true,
        ]);

        Http::fake([
            'wa.sendsnefru.xyz/api/create-message' => Http::response([
                'success' => true
            ], 200)
        ]);

        $this->sender->sendPlain('+201234567890', 'Test message');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa.sendsnefru.xyz/api/create-message' &&
                   $request['appkey'] === 'test-app-key' &&
                   $request['authkey'] === 'test-auth-key' &&
                   $request['to'] === '+201234567890' &&
                   $request['message'] === 'Test message' &&
                   $request['sandbox'] === 'true';
        });
    }

    public function test_sends_message_via_facebook()
    {
        config([
            'auth_otp.whatsapp.provider' => 'facebook',
            'auth_otp.whatsapp.token' => 'test-token',
            'auth_otp.whatsapp.phone_number_id' => 'test-phone-id',
        ]);

        Http::fake([
            'graph.facebook.com/v19.0/test-phone-id/messages' => Http::response([
                'success' => true
            ], 200)
        ]);

        $this->sender->sendPlain('+201234567890', 'Test message');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'graph.facebook.com/v19.0/test-phone-id/messages') &&
                   $request->header('Authorization')[0] === 'Bearer test-token' &&
                   $request['messaging_product'] === 'whatsapp' &&
                   $request['to'] === '+201234567890' &&
                   $request['type'] === 'text' &&
                   $request['text']['body'] === 'Test message';
        });
    }

    public function test_throws_exception_for_invalid_provider()
    {
        config([
            'auth_otp.whatsapp.provider' => 'invalid_provider'
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported WhatsApp provider: invalid_provider');

        $this->sender->sendPlain('+201234567890', 'Test message');
    }
}
