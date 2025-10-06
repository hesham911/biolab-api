<?php

namespace Tests\Unit\Services\Auth\Otp;

use App\Models\Customer;
use App\Models\Otp;
use App\Services\V1\Auth\Otp\OtpService;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    private OtpService $otpService;
    private WhatsappSender $whatsappSender;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->whatsappSender = $this->createMock(WhatsappSender::class);
        $this->otpService = new OtpService($this->whatsappSender);
    }

    public function test_generates_and_sends_otp_successfully()
    {
        $customer = Customer::factory()->create([
            'email' => 'test@example.com'
        ]);

        $this->whatsappSender
            ->expects($this->once())
            ->method('sendPlain')
            ->with($this->matchesRegularExpression('/^\+\d+$/'), $this->stringContains('OTP:'));

        $this->otpService->request([
            'channel' => 'whatsapp',
            'purpose' => 'reset',
            'phone' => '+201234567890',
            'user_type' => 'customer'
        ]);

        $this->assertDatabaseHas('otps', [
            'channel' => 'whatsapp',
            'destination' => '+201234567890',
            'purpose' => 'reset'
        ]);
    }

    public function test_verifies_otp_successfully()
    {
        $customer = Customer::factory()->create();
        $code = '123456';
        
        $otp = Otp::create([
            'otpable_type' => Customer::class,
            'otpable_id' => $customer->id,
            'channel' => 'whatsapp',
            'destination' => '+201234567890',
            'purpose' => 'reset',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'ip' => '127.0.0.1',
            'user_agent' => 'Test'
        ]);

        $token = $this->otpService->verify([
            'channel' => 'whatsapp',
            'purpose' => 'reset',
            'phone' => '+201234567890',
            'code' => $code,
            'user_type' => 'customer'
        ]);

        $this->assertNotNull($token);
        $this->assertDatabaseHas('otps', [
            'id' => $otp->id,
            'verified_at' => now()
        ]);
    }

    public function test_rejects_invalid_otp()
    {
        $customer = Customer::factory()->create();
        $code = '123456';
        
        Otp::create([
            'otpable_type' => Customer::class,
            'otpable_id' => $customer->id,
            'channel' => 'whatsapp',
            'destination' => '+201234567890',
            'purpose' => 'reset',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'ip' => '127.0.0.1',
            'user_agent' => 'Test'
        ]);

        $this->expectException(ValidationException::class);

        $this->otpService->verify([
            'channel' => 'whatsapp',
            'purpose' => 'reset',
            'phone' => '+201234567890',
            'code' => 'wrong_code',
            'user_type' => 'customer'
        ]);
    }

    public function test_rejects_expired_otp()
    {
        $customer = Customer::factory()->create();
        $code = '123456';
        
        Otp::create([
            'otpable_type' => Customer::class,
            'otpable_id' => $customer->id,
            'channel' => 'whatsapp',
            'destination' => '+201234567890',
            'purpose' => 'reset',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->subMinutes(1), // Expired
            'ip' => '127.0.0.1',
            'user_agent' => 'Test'
        ]);

        $this->expectException(ValidationException::class);

        $this->otpService->verify([
            'channel' => 'whatsapp',
            'purpose' => 'reset',
            'phone' => '+201234567890',
            'code' => $code,
            'user_type' => 'customer'
        ]);
    }

    public function test_changes_password_with_valid_token()
    {
        $customer = Customer::factory()->create();
        $code = '123456';
        
        $otp = Otp::create([
            'otpable_type' => Customer::class,
            'otpable_id' => $customer->id,
            'channel' => 'whatsapp',
            'destination' => '+201234567890',
            'purpose' => 'reset',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'verified_at' => now(),
            'session_token' => 'test_token',
            'ip' => '127.0.0.1',
            'user_agent' => 'Test'
        ]);

        $user = $this->otpService->changePasswordWithToken('test_token', 'new_password');

        $this->assertEquals($customer->id, $user->id);
        $this->assertTrue(Hash::check('new_password', $user->password));
        $this->assertDatabaseHas('otps', [
            'id' => $otp->id,
            'used_at' => now()
        ]);
    }
}
