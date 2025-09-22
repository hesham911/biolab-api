<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Sellers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/v1/sellers/login
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required','email:rfc,dns','max:255'],
            'password' => ['required','string','min:6'],
            'device'   => ['nullable','string','max:100'],
        ]);

        /** @var Seller|null $seller */
        $seller = Seller::query()
            ->where('email', $data['email'])
            ->whereNull('deleted_at')
            ->first();

        if (
            !$seller ||
            !$seller->is_active ||
            !Hash::check($data['password'], $seller->password)
        ) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $token = $seller->createToken($data['device'] ?? 'seller-app', ['seller'])->plainTextToken;

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'      => $token,
                'token_type' => 'Bearer',
                'customer'   => [
                    'id'              => $seller->id,
                    'name'            => $seller->name,
                    'email'           => $seller->email,
                ],
            ],
            200
        );
    }

    /**
     * GET /api/v1/sellers/me  (auth:sanctum, seller)
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Seller $seller */
        $seller = $request->user();

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            [
                'id'              => $seller->id,
                'name'            => $seller->name,
                'email'           => $seller->email,
                'is_active'       => (bool) $seller->is_active,
            ],
            200
        );
    }

    /**
     * POST /api/v1/sellers/logout  (auth:sanctum, seller)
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
     * POST /api/v1/sellers/password/update  (auth:sanctum, seller)
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password'      => ['required','string'],
            'new_password'          => ['required','string','min:6','confirmed'],
            // new_password_confirmation مطلوب تلقائيًا بسبب confirmed
        ]);

        /** @var Seller $seller */
        $seller = $request->user();

        if (!Hash::check($data['current_password'], $seller->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        $seller->password = $data['new_password'];
        $seller->save();
        $seller->tokens()->where('id','!=',$request->user()->currentAccessToken()->id)->delete();

        return $this->apiResponse(
            'success',
            __('passwords.changed'),
            null,
            null,
            200
        );
    }

    /**
     * POST /api/v1/sellers/password/forgot
     * يرسل لينك إعادة التعيين على البريد
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required','email:rfc,dns','max:255'],
        ]);

        $status = Password::broker('sellers')->sendResetLink([
            'email' => $data['email'],
        ]);

        if ($status === Password::RESET_LINK_SENT) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }

    /**
     * POST /api/v1/sellers/password/reset
     * يستقبل: token, email, password, password_confirmation
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token'                 => ['required','string'],
            'email'                 => ['required','email:rfc,dns','max:255'],
            'password'              => ['required','string','min:6','confirmed'],
        ]);

        $status = Password::broker('sellers')->reset(
            [
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $data['token'],
            ],
            function ($saleMan, $password) {
                /** @var Seller $seller */
                $seller->password = $password;
                $seller->save();
                $seller->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }
}
