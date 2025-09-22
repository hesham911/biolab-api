<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Stockers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Seller;
use App\Models\Stocker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/v1/stockers/login
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required','email:rfc,dns','max:255'],
            'password' => ['required','string','min:6'],
            'device'   => ['nullable','string','max:100'],
        ]);

        /** @var Stocker|null $stocker */
        $stocker = Stocker::query()
            ->where('email', $data['email'])
            ->whereNull('deleted_at')
            ->first();

        if (
            !$stocker ||
            !$stocker->is_active ||
            !Hash::check($data['password'], $stocker->password)
        ) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $token = $stocker->createToken($data['device'] ?? 'stocker-app', ['stocker'])->plainTextToken;

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'      => $token,
                'token_type' => 'Bearer',
                'customer'   => [
                    'id'              => $stocker->id,
                    'name'            => $stocker->name,
                    'email'           => $stocker->email,
                ],
            ],
            200
        );
    }

    /**
     * GET /api/v1/stockers/me  (auth:sanctum, stockers)
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Stocker $stocker */
        $stocker = $request->user();

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            [
                'id'              => $stocker->id,
                'name'            => $stocker->name,
                'email'           => $stocker->email,
                'is_active'       => (bool) $stocker->is_active,
            ],
            200
        );
    }

    /**
     * POST /api/v1/stockers/logout  (auth:sanctum, stocker)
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
     * POST /api/v1/stockers/password/update  (auth:sanctum, stocker)
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password'      => ['required','string'],
            'new_password'          => ['required','string','min:6','confirmed'],
            // new_password_confirmation مطلوب تلقائيًا بسبب confirmed
        ]);

        /** @var Stocker $stocker */
        $stocker = $request->user();

        if (!Hash::check($data['current_password'], $stocker->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        $stocker->password = $data['new_password']; // cast: hashed
        $stocker->save();

        $stocker->tokens()->where('id','!=',$request->user()->currentAccessToken()->id)->delete();

        return $this->apiResponse(
            'success',
            __('passwords.changed'),
            null,
            null,
            200
        );
    }

    /**
     * POST /api/v1/stockers/password/forgot
     * يرسل لينك إعادة التعيين على البريد
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required','email:rfc,dns','max:255'],
        ]);

        $status = Password::broker('stockers')->sendResetLink([
            'email' => $data['email'],
        ]);

        if ($status === Password::RESET_LINK_SENT) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }

    /**
     * POST /api/v1/stockers/password/reset
     * يستقبل: token, email, password, password_confirmation
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token'                 => ['required','string'],
            'email'                 => ['required','email:rfc,dns','max:255'],
            'password'              => ['required','string','min:6','confirmed'],
        ]);

        $status = Password::broker('stockers')->reset(
            [
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $data['token'],
            ],
            function ($stocker, $password) {
                /** @var Stocker $stocker */
                $stocker->password = $password; // cast: hashed
                $stocker->save();
                $stocker->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }
}
