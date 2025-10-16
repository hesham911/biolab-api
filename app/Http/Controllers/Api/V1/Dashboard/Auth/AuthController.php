<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        // 1) فاليديشن بسيط لحقل واحد
        $data = $request->validate([
            'login'    => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($data['login']);

        // 2) لو شكله Email بس مش صحيح، رجّع خطأ "صيغة البريد غير صحيحة"
        if (str_contains($login, '@') && filter_var($login, FILTER_VALIDATE_EMAIL) === false) {
            return response()->json([
                'errors' => ['login' => [__('validation.email', ['attribute' => 'email'])]],
            ], 422);
        }

        // 3) حدّد العمود: Email ولا Username
        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);
        $queryValue = $isEmail ? Str::lower($login) : $login;

        // 4) هات اليوزر
        $user = User::query()
            ->when($isEmail, fn ($q) => $q->where('email', $queryValue))
            ->when(!$isEmail, fn ($q) => $q->where('username', $queryValue))
            ->first();

        // 5) تحقق الباسورد
        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => __('auth.failed')], 422);
        }

        // 6) اصنع توكن Sanctum
        $token = $user->createToken('dashboard')->plainTextToken;

        // تحميل الأدوار والصلاحيات
        $user->load(['roles.permissions', 'media']);

        // استخراج الصلاحيات
        $permissions = $user->getAllPermissions()->map(function ($permission) {
            return [
                'id' => $permission->id,
                'name' => $permission->name,
                'slug_ar' => $permission->slug_ar,
                'slug_en' => $permission->slug_en,
                'group' => $permission->group,
                'group_label_ar' => $permission->group_label_ar,
                'group_label_en' => $permission->group_label_en,
            ];
        });

        // استخراج الأدوار
        $roles = $user->roles->map(function ($role) {
            return [
                'id' => $role->id,
                'name' => $role->name,
                'slug_ar' => $role->slug_ar,
                'slug_en' => $role->slug_en,
            ];
        });

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'type' => $user->type,
                'avatar' => $user->getFirstMediaUrl('images', 'thumb-webp') ?: $user->getFirstMediaUrl('images', 'thumb-jpg'),
                'roles' => $roles,
                'permissions' => $permissions,
            ],
        ]);
    }

    public function forgetPassword(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            return response()->json([
                'message' => __($status),
            ]);
        }

        return response()->json([
            'message' => __($status),
        ], 422);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));

                // Invalidate existing tokens after password reset
                if (method_exists($user, 'tokens')) {
                    $user->tokens()->delete();
                }
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => __($status),
            ]);
        }

        return response()->json([
            'message' => __($status),
        ], 422);
    }
}


