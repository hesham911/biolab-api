<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\UpdateProfileRequest;
use App\Http\Resources\V1\Admins\AdminResource;
use App\Models\User;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private readonly UpdateImageService $updater,
    ) {}

    public function login(Request $request): JsonResponse
    {
        // 1) فاليديشن بسيط لحقل واحد
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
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
            ->when(! $isEmail, fn ($q) => $q->where('username', $queryValue))
            ->first();

        // 5) تحقق الباسورد
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => __('auth.failed')], 422);
        }

        // 6) تحقق أن الحساب مفعّل
        if (! $user->is_active) {
            return response()->json([
                'statusMessage' => 'error',
                'message' => __('auth.account_inactive'),
                'errors' => [__('auth.account_inactive')],
            ], 422);
        }

        // 7) اصنع توكن Sanctum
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

    public function myProfile(Request $request): JsonResponse
    {
        $admin = Auth::user();
        $data = $admin->load(['media', 'phones', 'adminBranches', 'currentBranch', 'roles', 'roles.permissions']);

        return $this->apiResponse(
            'success Data return',
            __('admins.responses.show'),
            null,
            new AdminResource($data),
            200
        );
    }

    public function updateProfile(UpdateProfileRequest $request, PhoneService $phones): JsonResponse
    {

        $admin = User::query()->where('id', Auth::id())->first();
        if (! $admin) {
            return $this->apiResponse(
                'Not Find This User',
                __('admins.responses.Notfound'),
                null,
                $request->all(),
                200
            );
        }

        $admin->update($request->safe()->except(['image']));

        if ($request->hasFile('image')) {
            $this->updater->handle(
                model: $admin,
                file: $request->file('image'),
                collection: config('media.defaults.collection', 'images'),
                replaceMediaId: $request->integer('media_id') ?: null
            );
        }

        if ($request->has('phones')) {
            $admin->phones()->delete();

            $phonesData = $request->validated('phones', []);
            $phones->addMany($admin, $phonesData);
            if (! $admin->phones()->where('is_primary', true)->exists()) {
                $firstId = $admin->phones()->value('id');
                if ($firstId) {
                    $admin->phones()->update(['is_primary' => false]);
                    $admin->phones()->whereKey($firstId)->update(['is_primary' => true]);
                }
            }
        }

        return $this->apiResponse(
            'success Data return',
            __('admins.responses.update'),
            null,
            new AdminResource($admin->load('media')),
            200
        );
    }
}
