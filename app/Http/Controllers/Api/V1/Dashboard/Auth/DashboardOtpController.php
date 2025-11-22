<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Auth;

use App\Http\Controllers\Controller;
use App\Services\V1\Auth\DashboardUserOtpService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardOtpController extends Controller
{
    use ApiResponse;

    public function __construct(private DashboardUserOtpService $otp) {}

    /**
     * Guest: request OTP for dashboard User (forgot/change password).
     */
    public function requestGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email'])],
            'purpose' => ['nullable', Rule::in(['forgot_password', 'change_password'])],
            'email' => ['required', 'email', 'max:255'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'forgot_password';

        $sendRequest = $this->otp->request($data);

        if ($sendRequest['operation']) {
            return $this->apiResponse(
                'success',
                __('OTP sent.'),
                null,
                ['session_token' => $sendRequest['sessionToken']],
                200
            );
        }

        return $this->validationApiResponse(
            statusMessage: __('OTP not sent.'),
            errors: ['error' => __('auth.failed')],
            status: 400
        );
    }

    /**
     * Guest: verify OTP code for dashboard User.
     */
    public function verifyGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email'])],
            'purpose' => ['nullable', Rule::in(['forgot_password', 'change_password'])],
            'code' => ['required', 'string', 'size:6'],
            'session_token' => ['required', 'string', 'size:64'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'forgot_password';

        $token = $this->otp->verify($data);

        return $this->apiResponse(
            'success',
            __('OTP verified.'),
            null,
            ['otp_token' => $token],
            200
        );
    }

    /**
     * Guest: reset password using verified OTP token for dashboard User.
     */
    public function resetWithToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'otp_token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = $this->otp->changePasswordWithToken($data['otp_token'], $data['password']);

        return $this->apiResponse(
            'success',
            __('Password reset.'),
            null,
            ['user_id' => $user->id],
            200
        );
    }

    /**
     * Authenticated: request OTP for current dashboard User (change password).
     */
    public function requestAuth(Request $request): JsonResponse
    {
        $user = $request->user();

        // Dashboard uses User model for auth
        if (!($user instanceof \App\Models\User)) {
            abort(403, 'Forbidden: Only dashboard users can use this endpoint.');
        }

        $data = $request->validate([
            'channel' => ['required', Rule::in(['email'])],
            'purpose' => ['nullable', Rule::in(['change_password'])],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'change_password';
        $data['user'] = $user;

        $sendRequest = $this->otp->request($data);

        if ($sendRequest['operation']) {
            return $this->apiResponse(
                'success',
                __('OTP sent.'),
                null,
                ['session_token' => $sendRequest['sessionToken']],
                200
            );
        }

        return $this->validationApiResponse(
            statusMessage: __('OTP not sent.'),
            errors: ['error' => __('auth.failed')],
            status: 400
        );
    }

    /**
     * Authenticated: verify OTP for current dashboard User (change password).
     */
    public function verifyAuth(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!($user instanceof \App\Models\User)) {
            abort(403, 'Forbidden: Only dashboard users can use this endpoint.');
        }

        $data = $request->validate([
            'channel' => ['required', Rule::in(['email'])],
            'purpose' => ['nullable', Rule::in(['change_password'])],
            'code' => ['required', 'string', 'size:6'],
            'session_token' => ['required', 'string', 'size:64'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'change_password';

        $token = $this->otp->verify($data);

        return $this->apiResponse(
            'success',
            __('OTP verified.'),
            null,
            ['otp_token' => $token],
            200
        );
    }

    /**
     * Authenticated: change password for current dashboard User using OTP token.
     */
    public function changeWithToken(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!($user instanceof \App\Models\User)) {
            abort(403, 'Forbidden: Only dashboard users can use this endpoint.');
        }

        $data = $request->validate([
            'otp_token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $this->otp->changePasswordWithToken($data['otp_token'], $data['password']);

        return $this->apiResponse(
            'success',
            __('Password updated.'),
            null,
            null,
            200
        );
    }
}


