<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Exhibitions\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Exhibition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/v1/exhibitions/login
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required','email:rfc,dns','max:255'],
            'password' => ['required','string','min:6'],
            'device'   => ['nullable','string','max:100'],
        ]);

        /** @var Exhibition|null $exhibition */
        $exhibition = Exhibition::query()
            ->where('email', $data['email'])
            ->whereNull('deleted_at')
            ->first();

        if (
            !$exhibition ||
            !$exhibition->is_active ||
            !Hash::check($data['password'], $exhibition->password)
        ) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $token = $exhibition->createToken($data['device'] ?? 'exhibition-app', ['exhibition'])->plainTextToken;

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'      => $token,
                'token_type' => 'Bearer',
                'customer'   => [
                    'id'              => $exhibition->id,
                    'name'            => $exhibition->name,
                    'email'           => $exhibition->email,
                ],
            ],
            200
        );
    }

    /**
     * GET /api/v1/exhibitions/me  (auth:sanctum, exhibition)
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Exhibition $exhibition */
        $exhibition = $request->user();

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            [
                'id'              => $exhibition->id,
                'name'            => $exhibition->name,
                'email'           => $exhibition->email,
                'is_active'       => (bool) $exhibition->is_active,
            ],
            200
        );
    }

    /**
     * POST /api/v1/exhibitions/logout  (auth:sanctum, exhibition)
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
     * POST /api/v1/exhibitions/password/update  (auth:sanctum, exhibition)
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password'      => ['required','string'],
            'new_password'          => ['required','string','min:6','confirmed'],
        ]);

        /** @var Exhibition $exhibition */
        $exhibition = $request->user();

        if (!Hash::check($data['current_password'], $exhibition->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        $exhibition->password = $data['new_password'];
        $exhibition->save();

        return $this->apiResponse(
            'success',
            __('passwords.changed'),
            null,
            null,
            200
        );
    }

    /**
     * POST /api/v1/exhibitions/password/forgot
     * يرسل لينك إعادة التعيين على البريد
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required','email:rfc,dns','max:255'],
        ]);

        $status = Password::broker('exhibitions')->sendResetLink([
            'email' => $data['email'],
        ]);

        if ($status === Password::RESET_LINK_SENT) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }

    /**
     * POST /api/v1/exhibitions/password/reset
     * يستقبل: token, email, password, password_confirmation
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token'                 => ['required','string'],
            'email'                 => ['required','email:rfc,dns','max:255'],
            'password'              => ['required','string','min:6','confirmed'],
        ]);

        $status = Password::broker('exhibitions')->reset(
            [
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $data['token'],
            ],
            function ($exhibition, $password) {
                /** @var Exhibition $exhibition */
                $exhibition->password = $password;
                $exhibition->save();
                $exhibition->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }
}
