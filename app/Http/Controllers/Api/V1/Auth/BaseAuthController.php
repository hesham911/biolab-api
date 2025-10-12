<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\V1\Auth\Otp\OtpService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

abstract class BaseAuthController extends Controller
{
    use ApiResponse;

    protected OtpService $otpService;
    
    public function __construct(OtpService $otpService)
    {
        $this->otpService = $otpService;
    }

    abstract protected function getPasswordBroker(): string;
    
    abstract protected function getUserByPhone(string $phone);

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
        ]);

        $user = $this->getUserByPhone($data['phone']);
        
        if (!$user) {
            return $this->apiResponse('error', __('auth.failed'), ['phone' => [__('auth.failed')]], null, 422);
        }

        // Generate and send OTP
        $sent = $this->otpService->generateAndSendOtp($data['phone'], 'forget_password');

        if (!$sent) {
            return $this->apiResponse('error', __('auth.otp_failed'), ['phone' => [__('auth.otp_failed')]], null, 422);
        }

        return $this->apiResponse('success', __('passwords.otp_sent'), null, null, 200);
    }

    public function verifyForgotPasswordOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'code' => ['required', 'string', 'size:4'],
        ]);

        $verified = $this->otpService->verifyOtp($data['phone'], $data['code'], 'forget_password');

        if (!$verified) {
            return $this->apiResponse('error', __('auth.invalid_otp'), ['code' => [__('auth.invalid_otp')]], null, 422);
        }

        // Generate reset token
        $token = Str::random(60);
        
        // Store token in cache with phone number
        $key = 'pwd_reset_' . $data['phone'];
        cache()->put($key, $token, now()->addMinutes(10));

        return $this->apiResponse('success', __('passwords.otp_verified'), ['token' => $token], null, 200);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        // Verify token from cache
        $key = 'pwd_reset_' . $data['phone'];
        $storedToken = cache()->get($key);

        if (!$storedToken || $storedToken !== $data['token']) {
            return $this->apiResponse('error', __('passwords.token'), ['token' => [__('passwords.token')]], null, 422);
        }

        $user = $this->getUserByPhone($data['phone']);
        
        if (!$user) {
            return $this->apiResponse('error', __('auth.failed'), ['phone' => [__('auth.failed')]], null, 422);
        }

        // Update password
        $user->password = Hash::make($data['password']);
        $user->save();

        // Clear token
        cache()->forget($key);

        // Invalidate existing tokens
        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }

        return $this->apiResponse('success', __('passwords.reset'), null, null, 200);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'phone' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (!Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        // Send OTP for verification
        $sent = $this->otpService->generateAndSendOtp($data['phone'], 'change_password');

        if (!$sent) {
            return $this->apiResponse('error', __('auth.otp_failed'), ['phone' => [__('auth.otp_failed')]], null, 422);
        }

        return $this->apiResponse('success', __('passwords.otp_sent'), null, null, 200);
    }

    public function verifyChangePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:4'],
            'phone' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $verified = $this->otpService->verifyOtp($data['phone'], $data['code'], 'change_password');

        if (!$verified) {
            return $this->apiResponse('error', __('auth.invalid_otp'), ['code' => [__('auth.invalid_otp')]], null, 422);
        }

        $user = $request->user();
        $user->password = Hash::make($data['new_password']);
        $user->save();

        // Optionally invalidate other tokens
        $user->tokens()->where('id', '!=', $request->user()->currentAccessToken()->id)->delete();

        return $this->apiResponse('success', __('passwords.changed'), null, null, 200);
    }
}
