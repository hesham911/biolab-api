<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Deliveries\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Delivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/v1/deliveries/login
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required','email:rfc,dns','max:255'],
            'password' => ['required','string','min:6'],
            'device'   => ['nullable','string','max:100'],
        ]);

        /** @var Delivery|null $delivery */
        $delivery = Delivery::query()
            ->where('email', $data['email'])
            ->whereNull('deleted_at')
            ->first();

        if (
            !$delivery ||
            !$delivery->is_active ||
            !Hash::check($data['password'], $delivery->password)
        ) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // أنشئ توكن Sanctum بقدرة delivery (اختياري تستخدم abilities)
        $token = $delivery->createToken($data['device'] ?? 'delivery-app', ['delivery'])->plainTextToken;

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'      => $token,
                'token_type' => 'Bearer',
                'customer'   => [
                    'id'              => $delivery->id,
                    'name'            => $delivery->name,
                    'email'           => $delivery->email,
                ],
            ],
            200
        );
    }

    /**
     * GET /api/v1/deliveries/me  (auth:sanctum, delivery)
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Delivery $delivery */
        $delivery = $request->user();

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            [
                'id'              => $delivery->id,
                'name'            => $delivery->name,
                'email'           => $delivery->email,
                'is_active'       => (bool) $delivery->is_active,
            ],
            200
        );
    }

    /**
     * POST /api/v1/deliveries/logout  (auth:sanctum, delivery)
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
     * POST /api/v1/deliveries/password/update  (auth:sanctum, delivery)
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password'      => ['required','string'],
            'new_password'          => ['required','string','min:6','confirmed'],
            // new_password_confirmation مطلوب تلقائيًا بسبب confirmed
        ]);

        /** @var Delivery $delivery */
        $delivery = $request->user();

        if (!Hash::check($data['current_password'], $delivery->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        $delivery->password = $data['new_password']; // cast: hashed
        $delivery->save();

        $delivery->tokens()->where('id','!=',$request->user()->currentAccessToken()->id)->delete();

        return $this->apiResponse(
            'success',
            __('passwords.changed'),
            null,
            null,
            200
        );
    }

    /**
     * POST /api/v1/deliveries/password/forgot
     * يرسل لينك إعادة التعيين على البريد
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required','email:rfc,dns','max:255'],
        ]);

        $status = Password::broker('deliveries')->sendResetLink([
            'email' => $data['email'],
        ]);

        if ($status === Password::RESET_LINK_SENT) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }

    /**
     * POST /api/v1/deliveries/password/reset
     * يستقبل: token, email, password, password_confirmation
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token'                 => ['required','string'],
            'email'                 => ['required','email:rfc,dns','max:255'],
            'password'              => ['required','string','min:6','confirmed'],
        ]);

        $status = Password::broker('deliveries')->reset(
            [
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $data['token'],
            ],
            function ($customer, $password) {
                /** @var Delivery $delivery */
                $delivery->password = $password;
                $delivery->save();
                $delivery->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }
}
