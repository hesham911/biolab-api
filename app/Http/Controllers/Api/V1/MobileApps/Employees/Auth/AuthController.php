<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Employees\Auth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Phone;
use App\Services\V1\Auth\Otp\OtpService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    use ApiResponse;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login'    => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:6'],
            'device'   => ['nullable', 'string', 'max:100'],
        ]);

        $login   = trim($data['login']);
        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);
        $isPhone = preg_match('/^\+?[\d\s-]+$/', $login);

        /** @var Employee|null $employee */
        $employee  = null;
        $loginType = null;

        if ($isEmail) {
            $employee  = Employee::where('email', $login)->first();
            $loginType = 'email';
        } elseif ($isPhone) {
            // ابحث بالـ Phone model (number/e164)
            $normalized = preg_replace('/[\s-]+/', '', $login);
            $phone = Phone::query()
                ->where('number', $normalized)
                ->orWhere('e164', $normalized)
                ->first();

            if ($phone && $phone->phoneable) {
                $employee = Employee::query()
                    ->where('employable_type', get_class($phone->phoneable))
                    ->where('employable_id', $phone->phoneable->id)
                    ->first();
            }

            $loginType = 'phone';
        } else {
            $employee  = Employee::where('username', $login)->first();
            $loginType = 'username';
        }

        if (! $employee) {
            $messages = [
                'email'    => __('auth.email_not_found'),
                'phone'    => __('auth.phone_not_found'),
                'username' => __('auth.username_not_found'),
            ];

            return $this->apiResponse(
                'error',
                __('auth.failed'),
                ['login' => [$messages[$loginType] ?? __('auth.failed')]],
                null,
                422
            );
        }

        if (! $employee->is_active) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                ['login' => [__('auth.account_inactive')]],
                null,
                422
            );
        }

        if (! Hash::check($data['password'], $employee->password)) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                ['password' => [__('auth.password_incorrect')]],
                null,
                422
            );
        }

        // احسب الـ abilities الصحيحة
        // 1) لو في method جاهزة على Employee استخدمها
        if (method_exists($employee, 'defaultAbilities')) {
            $abilities = (array) $employee->defaultAbilities();
        } else {
            // 2) fallback ذكي حسب type/employable_type
            $empType = strtolower((string) $employee->type);
            $abilities = in_array($empType, ['customer','engineer','seller','stocker','exhibition','dashboard'], true)
                ? [$empType]
                : (function () use ($employee) {
                    $map = [
                        \App\Models\Customer::class   => 'customer',
                        \App\Models\Engineer::class   => 'engineer',
                        \App\Models\Seller::class     => 'seller',
                        \App\Models\Stocker::class    => 'stocker',
                        \App\Models\Exhibition::class => 'exhibition',
                    ];
                    $ability = $map[$employee->employable_type] ?? 'dashboard';
                    return [$ability];
                })();
        }

        // إصدار التوكن بالقدرات الصحيحة (مهم!)
        $tokenName = $data['device'] ?? 'mobile-app';
        $token     = $employee->createToken($tokenName, $abilities)->plainTextToken;

        // (اختياري) لو الـ employable نفسه له is_active شيّك عليه
        if (property_exists($employee->employable ?? (object) [], 'is_active')) {
            $isEmployableActive = (bool) data_get($employee->employable, 'is_active', true);
            if (! $isEmployableActive) {
                return $this->apiResponse(
                    'error',
                    __('auth.failed'),
                    ['login' => [__('auth.account_inactive')]],
                    null,
                    422
                );
            }
        }

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'       => $token,
                'token_type'  => 'Bearer',
                'abilities'   => $abilities,
                'employee'    => [
                    'id'         => $employee->id,
                    'name'       => $employee->name,
                    'email'      => $employee->email,
                    'username'   => $employee->username,
                    'type'       => $employee->type,
                    'model_type' => class_basename($employee->employable_type),
                    'model_id'   => $employee->employable_id,
                ],
            ],
            200
        );
    }

    /**
     * GET /api/v1/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $employable = $employee->employable;
        $data = [
            'id'       => $employee->id,
            'name'     => $employee->name,
            'email'    => $employee->email,
            'username' => $employee->username,
            'type'     => $employee->type,
            'is_active' => (bool) $employee->is_active,
        ];

        // Add employable-specific data if available
        if ($employable) {
            if (method_exists($employable, 'getAttribute')) {
                if ($employable->getAttribute('organization_id')) {
                    $data['organization_id'] = $employable->organization_id;
                }
            }
        }

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            $data,
            200
        );
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->apiResponse(
            'success',
            __('auth.logout'),
            null,
            null,
            200
        );
    }

    /**
     * POST /api/v1/auth/password/otp
     */
    public function requestPasswordOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $data = $request->validate([
            'otp_type' => ['required', 'in:email,phone'],
            'phone' => ['required_if:otp_type,phone', 'string', 'max:20'],
        ]);

        /** @var Employee $employee */
        $employee = $request->user();

        try {
            $channel = $data['otp_type'] === 'phone' ? 'whatsapp' : 'email';
            
            $otpService->request([
                'channel' => $channel,
                'purpose' => 'update',
                'user' => $employee,
                'phone' => $data['phone'] ?? null,
            ]);

            $message = $data['otp_type'] === 'email' 
                ? __('auth.otp_sent_email')
                : __('auth.otp_sent_whatsapp');

            return $this->apiResponse('success', $message, null, null, 200);
        } catch (ValidationException $e) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                $e->errors(),
                null,
                422
            );
        }
    }

    /**
     * POST /api/v1/auth/password/update
     */
    public function updatePassword(Request $request, OtpService $otpService): JsonResponse
    {
        $data = $request->validate([
            'otp_type' => ['required', 'in:email,phone'],
            'code' => ['required', 'string', 'size:6'],
            'new_password' => ['required', 'string', 'min:6', 'confirmed'],
            'phone' => ['required_if:otp_type,phone', 'string', 'max:20'],
        ]);

        /** @var Employee $employee */
        $employee = $request->user();

        try {
            $channel = $data['otp_type'] === 'phone' ? 'whatsapp' : 'email';
            
            // Verify OTP for authenticated user
            $sessionToken = $otpService->verify([
                'channel' => $channel,
                'purpose' => 'update',
                'user' => $employee,
                'code' => $data['code'],
                'phone' => $data['phone'] ?? null,
            ]);

            // Change password using session token
            $otpService->changePasswordWithToken($sessionToken, $data['new_password']);

            return $this->apiResponse('success', __('passwords.changed'), null, null, 200);
        } catch (ValidationException $e) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                $e->errors(),
                null,
                422
            );
        }
    }

    /**
     * POST /api/v1/auth/password/forgot
     */
    /**
     * Step 1: Request OTP for password reset
     * POST /api/v1/auth/password/forgot
     */
    public function forgotPassword(Request $request, OtpService $otpService): JsonResponse
    {
        $data = $request->validate([
            'otp_type' => ['required', 'in:email,phone'],
            'email' => ['required_if:otp_type,email', 'email:rfc,dns', 'max:255'],
            'phone' => ['required_if:otp_type,phone', 'string', 'max:20'],
        ]);

        try {
            $channel = $data['otp_type'] === 'phone' ? 'whatsapp' : 'email';
            
            $otpService->request([
                'channel' => $channel,
                'purpose' => 'reset',
                'user_type' => 'employee',
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
            ]);

            $message = $data['otp_type'] === 'email' 
                ? __('auth.otp_sent_email')
                : __('auth.otp_sent_whatsapp');

            return $this->apiResponse('success', $message, null, [
                'otp_type' => $data['otp_type'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
            ], 200);
        } catch (ValidationException $e) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                $e->errors(),
                null,
                422
            );
        }
    }

    /**
     * Step 2: Verify OTP code
     * POST /api/v1/auth/password/verify-otp
     */
    public function verifyResetOtp(Request $request, OtpService $otpService): JsonResponse
    {
        $data = $request->validate([
            'otp_type' => ['required', 'in:email,phone'],
            'code' => ['required', 'string', 'size:6'],
            'email' => ['required_if:otp_type,email', 'email:rfc,dns', 'max:255'],
            'phone' => ['required_if:otp_type,phone', 'string', 'max:20'],
        ]);

        try {
            $channel = $data['otp_type'] === 'phone' ? 'whatsapp' : 'email';
            
            // Verify OTP and get session token
            $sessionToken = $otpService->verify([
                'channel' => $channel,
                'purpose' => 'reset',
                'user_type' => 'employee',
                'code' => $data['code'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
            ]);

            return $this->apiResponse('success', __('auth.otp_verified'), null, [
                'session_token' => $sessionToken,
            ], 200);
        } catch (ValidationException $e) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                $e->errors(),
                null,
                422
            );
        }
    }

    /**
     * Step 3: Set new password using verified OTP session
     * POST /api/v1/auth/password/reset
     */
    public function resetPassword(Request $request, OtpService $otpService): JsonResponse
    {
        $data = $request->validate([
            'session_token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        try {
            // Change password using session token
            $employee = $otpService->changePasswordWithToken($data['session_token'], $data['password']);

            return $this->apiResponse('success', __('passwords.reset'), null, null, 200);
        } catch (ValidationException $e) {
            return $this->apiResponse(
                'error',
                __('auth.failed'),
                $e->errors(),
                null,
                422
            );
        }
    }
}
