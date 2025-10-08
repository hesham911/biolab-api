<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Customers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Employee;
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

        // Find employee with email and customer type
        /** @var Employee|null $employee */
        $employee = Employee::query()
            ->where('email', $data['email'])
            ->where('type', 'customer')
            ->whereNull('deleted_at')
            ->first();

        if (
            !$employee ||
            !$employee->is_active ||
            !Hash::check($data['password'], $employee->password)
        ) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // Get the customer from the employee relationship
        /** @var Customer|null $customer */
        $customer = $employee->employable;

        if (!$customer || !$customer->is_active) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // Create token using the employee (which handles authentication)
        $token = $employee->createToken($data['device'] ?? 'customer-app', ['customer'])->plainTextToken;

        return $this->apiResponse(
            'success',
            __('auth.login'),
            null,
            [
                'token'      => $token,
                'token_type' => 'Bearer',
                'customer'   => [
                    'id'              => $customer->id,
                    'name'            => $employee->name,
                    'email'           => $employee->email,
                    'organization_id' => $customer->organization_id,
                    'type'            => $employee->type,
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
        /** @var Employee $employee */
        $employee = $request->user();
        /** @var Customer $customer */
        $customer = $employee->employable;

        return $this->apiResponse(
            'success',
            __('auth.me'),
            null,
            [
                'id'              => $customer->id,
                'name'            => $employee->name,
                'email'           => $employee->email,
                'organization_id' => $customer->organization_id,
                'type'            => $employee->type,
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

        /** @var Employee $employee */
        $employee = $request->user();

        if (!Hash::check($data['current_password'], $employee->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('passwords.current_mismatch')],
            ]);
        }

        $employee->password = $data['new_password']; // cast: hashed
        $employee->save();

        // (اختياري) احذف كل التوكنات القديمة ما عدا الحالي
        // $employee->tokens()->where('id','!=',$request->user()->currentAccessToken()->id)->delete();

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

        // Use employees broker since customers now authenticate through employees
        $status = Password::broker('employees')->sendResetLink([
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

        // Use employees broker since customers now authenticate through employees
        $status = Password::broker('employees')->reset(
            [
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $data['token'],
            ],
            function ($employee, $password) {
                /** @var Employee $employee */
                $employee->password = $password; // cast: hashed
                $employee->save();
                // أمان: احذف كل التوكنات بعد إعادة التعيين
                $employee->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->apiResponse('success', __($status), null, null, 200);
        }

        return $this->apiResponse('error', __($status), ['email' => [__($status)]], null, 422);
    }
}
