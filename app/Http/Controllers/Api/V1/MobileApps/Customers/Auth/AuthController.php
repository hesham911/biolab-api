<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Customers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/v1/customers/login
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required','email:rfc,dns','max:255'],
            'password' => ['required','string','min:6'],
            'device'   => ['nullable','string','max:100'],
        ]);

        /** @var Customer|null $customer */
        $customer = Customer::query()
            ->where('email', $data['email'])
            ->whereNull('deleted_at')
            ->first();

        if (
            !$customer ||
            !$customer->is_active ||
            !Hash::check($data['password'], $customer->password)
        ) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // أنشئ توكن Sanctum بقدرة customer (اختياري تستخدم abilities)
        $token = $customer->createToken($data['device'] ?? 'customer-app', ['customer'])->plainTextToken;

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'      => $token,
                'token_type' => 'Bearer',
                'customer'   => [
                    'id'              => $customer->id,
                    'name'            => $customer->name,
                    'email'           => $customer->email,
                    'organization_id' => $customer->organization_id,
                    'type'            => $customer->type,
                ],
            ],
            200
        );
    }

    /**
     * GET /api/v1/customers/me  (auth:sanctum, customer)
     */
    public function me(Request $request)
    {
        /** @var Customer $customer */
        $customer = $request->user();

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            [
                'id'              => $customer->id,
                'name'            => $customer->name,
                'email'           => $customer->email,
                'organization_id' => $customer->organization_id,
                'type'            => $customer->type,
                'is_active'       => (bool) $customer->is_active,
            ],
            200
        );
    }

    /**
     * POST /api/v1/customers/logout  (auth:sanctum, customer)
     */
    public function logout(Request $request)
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
     * POST /api/v1/customers/password/update  (auth:sanctum, customer)
     */
    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password'      => ['required','string'],
            'new_password'          => ['required','string','min:6','confirmed'],
            // new_password_confirmation مطلوب تلقائيًا بسبب confirmed
        ]);

        /** @var Customer $customer */
        $customer = $request->user();

        if (!Hash::check($data['current_password'], $customer->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        $customer->password = $data['new_password']; // cast: hashed
        $customer->save();

        // (اختياري) احذف كل التوكنات القديمة ما عدا الحالي
        // $customer->tokens()->where('id','!=',$request->user()->currentAccessToken()->id)->delete();

        return $this->apiResponse(
            'success',
            __('passwords.changed'),
            null,
            null,
            200
        );
    }

    /**
     * POST /api/v1/customers/password/forgot
     * يرسل لينك إعادة التعيين على البريد
     */
    public function forgotPassword(Request $request)
    {
        $data = $request->validate([
            'email' => ['required','email:rfc,dns','max:255'],
        ]);

        $status = Password::broker('customers')->sendResetLink([
            'email' => $data['email'],
        ]);

        if ($status === Password::RESET_LINK_SENT) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }

    /**
     * POST /api/v1/customers/password/reset
     * يستقبل: token, email, password, password_confirmation
     */
    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token'                 => ['required','string'],
            'email'                 => ['required','email:rfc,dns','max:255'],
            'password'              => ['required','string','min:6','confirmed'],
        ]);

        $status = Password::broker('customers')->reset(
            [
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $data['token'],
            ],
            function ($customer, $password) {
                /** @var Customer $customer */
                $customer->password = $password; // cast: hashed
                $customer->save();
                // أمان: احذف كل التوكنات بعد إعادة التعيين
                $customer->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }
}
