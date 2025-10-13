<?php

namespace Tests\Unit\Services\Auth\Otp;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Otp;
use App\Models\Phone;
use App\Services\V1\Auth\Otp\OtpService;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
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

    public function test_email_otp_request_for_existing_employee()
    {
        Notification::fake();

        $employee = Employee::factory()->create([
            'email' => 'test@example.com'
        ]);

        $sessionToken = $this->otpService->request([
            'channel' => 'email',
            'purpose' => 'forgot_password',
            'email'   => 'test@example.com',
        ]);

        $this->assertNotEmpty($sessionToken);
        $this->assertDatabaseHas('otps', [
            'channel'                => 'email',
            'destination'            => 'test@example.com',
            'destination_normalized' => 'test@example.com',
            'purpose'                => 'forgot_password',
            'employee_id'            => $employee->id,
        ]);
    }

    public function test_email_otp_request_for_non_existing_employee()
    {
        Notification::fake();

        $sessionToken = $this->otpService->request([
            'channel' => 'email',
            'purpose' => 'forgot_password',
            'email'   => 'nonexistent@example.com',
        ]);

        // Should still return session token (no existence disclosure)
        $this->assertNotEmpty($sessionToken);
        
        // OTP created but with null employee_id
        $this->assertDatabaseHas('otps', [
            'channel'                => 'email',
            'destination_normalized' => 'nonexistent@example.com',
            'purpose'                => 'forgot_password',
            'employee_id'            => null,
        ]);
    }

    public function test_whatsapp_otp_request_for_existing_employee()
    {
        $customer = Customer::factory()->create();
        $employee = Employee::factory()->create([
            'employable_type' => Customer::class,
            'employable_id'   => $customer->id,
        ]);

        $phone = Phone::create([
            'phoneable_type' => Customer::class,
            'phoneable_id'   => $customer->id,
            'number'         => '+201234567890',
            'e164'           => '+201234567890',
            'is_primary'     => true,
        ]);

        $this->whatsappSender
            ->expects($this->once())
            ->method('sendPlain')
            ->with('+201234567890', $this->stringContains('password reset code'));

        $sessionToken = $this->otpService->request([
            'channel' => 'whatsapp',
            'purpose' => 'forgot_password',
            'phone'   => '+201234567890',
        ]);

        $this->assertNotEmpty($sessionToken);
        $this->assertDatabaseHas('otps', [
            'channel'                => 'whatsapp',
            'destination_normalized' => '+201234567890',
            'purpose'                => 'forgot_password',
            'employee_id'            => $employee->id,
        ]);
    }

    public function test_whatsapp_otp_request_for_non_existing_phone()
    {
        $this->whatsappSender
            ->expects($this->never())
            ->method('sendPlain');

        $sessionToken = $this->otpService->request([
            'channel' => 'whatsapp',
            'purpose' => 'forgot_password',
            'phone'   => '+201234567890',
        ]);

        // Should still return session token (no existence disclosure)
        $this->assertNotEmpty($sessionToken);
        
        // OTP created but with null employee_id and no message sent
        $this->assertDatabaseHas('otps', [
            'channel'                => 'whatsapp',
            'destination_normalized' => '+201234567890',
            'purpose'                => 'forgot_password',
            'employee_id'            => null,
        ]);
    }

    public function test_verifies_otp_successfully()
    {
        $employee = Employee::factory()->create();
        $code = '123456';
        $sessionToken = 'test_session_token_' . bin2hex(random_bytes(16));
        
        $otp = Otp::create([
            'employee_id'            => $employee->id,
            'channel'                => 'email',
            'destination'            => 'test@example.com',
            'destination_normalized' => 'test@example.com',
            'purpose'                => 'forgot_password',
            'code_hash'              => Hash::make($code),
            'session_token'          => $sessionToken,
            'expires_at'             => now()->addMinutes(10),
            'ip'                     => '127.0.0.1',
            'user_agent'             => 'Test'
        ]);

        $newToken = $this->otpService->verify([
            'channel'       => 'email',
            'purpose'       => 'forgot_password',
            'code'          => $code,
            'session_token' => $sessionToken,
        ]);

        $this->assertNotNull($newToken);
        $this->assertNotEquals($sessionToken, $newToken); // Token should be rotated
        
        $otp->refresh();
        $this->assertNotNull($otp->verified_at);
        $this->assertEquals($newToken, $otp->session_token);
    }

    public function test_rejects_invalid_otp()
    {
        $employee = Employee::factory()->create();
        $code = '123456';
        $sessionToken = 'test_session_token_' . bin2hex(random_bytes(16));
        
        Otp::create([
            'employee_id'            => $employee->id,
            'channel'                => 'email',
            'destination'            => 'test@example.com',
            'destination_normalized' => 'test@example.com',
            'purpose'                => 'forgot_password',
            'code_hash'              => Hash::make($code),
            'session_token'          => $sessionToken,
            'expires_at'             => now()->addMinutes(10),
            'ip'                     => '127.0.0.1',
            'user_agent'             => 'Test'
        ]);

        $this->expectException(ValidationException::class);

        $this->otpService->verify([
            'channel'       => 'email',
            'purpose'       => 'forgot_password',
            'code'          => 'wrong_code',
            'session_token' => $sessionToken,
        ]);
    }

    public function test_rejects_expired_otp()
    {
        $employee = Employee::factory()->create();
        $code = '123456';
        $sessionToken = 'test_session_token_' . bin2hex(random_bytes(16));
        
        Otp::create([
            'employee_id'            => $employee->id,
            'channel'                => 'email',
            'destination'            => 'test@example.com',
            'destination_normalized' => 'test@example.com',
            'purpose'                => 'forgot_password',
            'code_hash'              => Hash::make($code),
            'session_token'          => $sessionToken,
            'expires_at'             => now()->subMinutes(1), // Expired
            'ip'                     => '127.0.0.1',
            'user_agent'             => 'Test'
        ]);

        $this->expectException(ValidationException::class);

        $this->otpService->verify([
            'channel'       => 'email',
            'purpose'       => 'forgot_password',
            'code'          => $code,
            'session_token' => $sessionToken,
        ]);
    }

    public function test_changes_password_with_valid_token()
    {
        $employee = Employee::factory()->create([
            'password' => Hash::make('old_password')
        ]);
        $sessionToken = 'test_token_' . bin2hex(random_bytes(16));
        
        $otp = Otp::create([
            'employee_id'            => $employee->id,
            'channel'                => 'email',
            'destination'            => 'test@example.com',
            'destination_normalized' => 'test@example.com',
            'purpose'                => 'forgot_password',
            'code_hash'              => Hash::make('123456'),
            'session_token'          => $sessionToken,
            'expires_at'             => now()->addMinutes(10),
            'verified_at'            => now(),
            'ip'                     => '127.0.0.1',
            'user_agent'             => 'Test'
        ]);

        $returnedEmployee = $this->otpService->changePasswordWithToken($sessionToken, 'new_password');

        $this->assertEquals($employee->id, $returnedEmployee->id);
        $this->assertTrue(Hash::check('new_password', $returnedEmployee->password));
        
        $otp->refresh();
        $this->assertNotNull($otp->used_at);
    }

    public function test_cooldown_prevents_rapid_requests()
    {
        $employee = Employee::factory()->create(['email' => 'test@example.com']);

        // First request should succeed
        $this->otpService->request([
            'channel' => 'email',
            'purpose' => 'forgot_password',
            'email'   => 'test@example.com',
        ]);

        // Second request within cooldown should fail
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Wait before requesting another code');

        $this->otpService->request([
            'channel' => 'email',
            'purpose' => 'forgot_password',
            'email'   => 'test@example.com',
        ]);
    }

    public function test_attempts_increment_and_lockout()
    {
        $employee = Employee::factory()->create();
        $code = '123456';
        $sessionToken = 'test_session_token_' . bin2hex(random_bytes(16));
        
        $otp = Otp::create([
            'employee_id'            => $employee->id,
            'channel'                => 'email',
            'destination'            => 'test@example.com',
            'destination_normalized' => 'test@example.com',
            'purpose'                => 'forgot_password',
            'code_hash'              => Hash::make($code),
            'session_token'          => $sessionToken,
            'expires_at'             => now()->addMinutes(10),
            'attempts'               => 4, // One attempt before max
            'ip'                     => '127.0.0.1',
            'user_agent'             => 'Test'
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Too many attempts');

        // This should fail because attempts will reach max
        $this->otpService->verify([
            'channel'       => 'email',
            'purpose'       => 'forgot_password',
            'code'          => 'wrong_code',
            'session_token' => $sessionToken,
        ]);
    }
}
