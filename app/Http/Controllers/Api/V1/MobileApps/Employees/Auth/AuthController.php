<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Employees\Auth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Phone;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;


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

        if (! $employee->employable?->is_active) {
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
                    'image'      => $employee->employable->getMedia('images'),
                    'model_type' => class_basename($employee->employable_type),
                    'model_id'   => $employee->employable_id,
                ],
            ],
            200
        );
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Employee $employee */
        $employee = $request->user();
        $employable = $employee->employable;

        $available = null;
        if ($employable && method_exists($employable, 'branches') && $employable->current_branch_id) {
            $branch = $employable->branches()
                ->where('branches.id', $employable->current_branch_id)
                ->first();
            $available = (bool)$branch?->pivot?->is_available ?? null;
        }

        $data = [
            'id'       => $employee->id,
            'name'     => $employee->name,
            'email'    => $employee->email,
            'username' => $employee->username,
            'type'     => $employee->type,
            'image'    => $employable->getMedia('images'),
            'current_branch_id' => $employable->current_branch_id,
            'is_available' => $available,
            'is_active' => (bool) $employee->is_active,
        ];

        // Add employable-specific data if available
        if ($employable) {
            if (method_exists($employable, 'getAttribute')) {
                if ($employable->getAttribute('organization_id')) {
                    $data['organization_id'] = $employable->organization_id;
                    unset($data['current_branch_id'], $data['is_available']);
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

    public function updateProfile(Request $request)
    {
        $employee =$request->user();
        $validator = Validator::make($request->all(),[
            'name'       => ['nullable','sometimes', 'string', 'max:255'],
            'username'   => ['nullable','sometimes', 'string', 'max:255',
                Rule::unique('employees', 'username')->ignore($employee->id),
                ],
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
                Rule::unique('employees', 'email')->ignore($employee->id),
            ],
            'password'   => ['nullable','sometimes', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse(
                statusMessage: 'validation_error',
                errors: $validator->errors()->toArray(),
                status: 422
            );
        }
        $employee->update([
            'name'      => $request->name ??  $employee->name,
            'username'  => $request->username ??  $employee->username,
            'email'     => $request->email ??  $employee->email,
            'password'  => $request->password ? bcrypt($request->password) : $employee->password,
        ]);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success to update info',
            data: $employee,
            status: 200
        );
    }
}
