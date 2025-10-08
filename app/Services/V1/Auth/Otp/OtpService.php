<?php

namespace App\Services\V1\Auth\Otp;

use App\Models\Otp;
use App\Notifications\V1\Auth\OtpCodeNotification;
use App\Services\V1\Phone\PhoneNormalizer;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public function __construct(protected WhatsappSender $wa) {}

    protected function ttl(): int { return (int) config('auth_otp.ttl_minutes', 10); }
    protected function maxAttempts(): int { return (int) config('auth_otp.max_attempts', 5); }
    protected function cooldown(): int { return (int) config('auth_otp.resend_cooldown_seconds', 60); }

    /**
     * اطلب إرسال OTP
     * params:
     * - channel: email|whatsapp
     * - purpose: reset|update|...
     * - user_type?: alias الموجود في config(auth_otp.user_types) (ضروري في guest/reset)
     * - email?   (لو channel=email)
     * - phone?   (لو channel=whatsapp)
     * - user?    (Model|Authenticatable) في حالة authenticated
     */
    public function request(array $params): string
    {
        $channel  = $params['channel'] ?? null; // email|whatsapp
        $purpose  = $params['purpose'] ?? 'reset';
        $ttl      = $this->ttl();

        if (!in_array($channel, ['email','whatsapp'], true)) {
            throw ValidationException::withMessages(['channel' => [__('Invalid channel.')]]);
        }

        // 1) Resolve المستلم (otpable + destination)
        [$otpable, $destination] = $this->resolveOtpRecipient($params);

        // 2) Throttle بسيط على نفس destination + purpose
        $last = Otp::query()
            ->where('destination', $destination)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->latest('id')->first();

        if ($last && $last->created_at->gt(now()->subSeconds($this->cooldown()))) {
            throw ValidationException::withMessages([
                'channel' => [__('Wait before requesting another code.')],
            ]);
        }

        // 3) توليد وتخزين
        $code = (string) random_int(100000, 999999);
        $sessionToken = Str::random(64);

        Otp::create([
            'otpable_type' => $otpable?->getMorphClass(),
            'otpable_id'   => $otpable?->getKey(),
            'channel'      => $channel,
            'destination'  => $destination,
            'purpose'      => $purpose,
            'code_hash'    => Hash::make($code),
            'expires_at'   => now()->addMinutes($ttl),
            'session_token' => $sessionToken,
            'ip'           => request()->ip(),
            'user_agent'   => (string) request()->userAgent(),
        ]);

        // 4) إرسال
        if ($channel === 'email') {
            if ($otpable && method_exists($otpable, 'notify')) {
                $otpable->notify(new OtpCodeNotification($code, $purpose, $ttl));
            } else {
                \Illuminate\Support\Facades\Notification::route('mail', $destination)
                    ->notify(new OtpCodeNotification($code, $purpose, $ttl));
            }
        } else {
            $msg = $this->getOtpMessage($code, $purpose, $ttl);
            $this->wa->sendPlain($destination, $msg);
        }

        return $sessionToken;
    }

    /**
     * تحقق من الكود → يرجّع session_token
     * params: channel, purpose, user_type? , email?/phone?, user?
     */
    public function verify(array $params): string
    {
        $channel = $params['channel'] ?? null;
        $purpose = $params['purpose'] ?? 'reset';
        $code    = (string)($params['code'] ?? '');

        if (!in_array($channel, ['email','whatsapp'], true)) {
            throw ValidationException::withMessages(['channel' => [__('Invalid channel.')]]);
        }

        [, $destination] = $this->resolveOtpRecipient($params);

        $sessionToken = $params['session_token'] ?? null;
        
        /** @var Otp|null $otp */
        $otpQuery = Otp::query()
            ->where('destination', $destination)
            ->where('purpose', $purpose)
            ->whereNull('used_at');
            
        if ($sessionToken) {
            $otpQuery->where('session_token', $sessionToken);
        }
        
        $otp = $otpQuery->orderByDesc('id')->first();

        if (!$otp || $otp->expires_at->lt(now())) {
            throw ValidationException::withMessages(['code' => [__('Code expired or invalid.')]]);
        }

        if ($otp->attempts >= $this->maxAttempts()) {
            throw ValidationException::withMessages(['code' => [__('Too many attempts. Request a new code.')]]);
        }

        $otp->increment('attempts');

        if (!Hash::check($code, $otp->code_hash)) {
            throw ValidationException::withMessages(['code' => [__('Invalid code.')]]);
        }

        $otp->verified_at   = now();
        $otp->session_token = Str::random(64);
        $otp->save();

        return $otp->session_token;
    }

    /**
     * استهلاك التوكن لتغيير كلمة السر (يعيد الـ otpable)
     * كل الموديلات المستهدفة لازم يبقى عندها عمود password (Authenticatable)
     */
    public function changePasswordWithToken(string $sessionToken, string $newPassword): Model|Authenticatable
    {
        /** @var Otp|null $otp */
        $otp = Otp::query()
            ->where('session_token', $sessionToken)
            ->whereNull('used_at')
            ->first();

        if (!$otp || !$otp->verified_at || $otp->expires_at->lt(now())) {
            throw ValidationException::withMessages(['token' => [__('OTP session invalid or expired.')]]);
        }

        // حدّد الموديل المستهدف
        $otpable = $otp->otpable ?? $this->findByDestination($otp->channel, $otp->destination, null);

        if (!$otpable) {
            throw ValidationException::withMessages(['token' => [__('User not found.')]]);
        }

        // عيّن الباسورد (Laravel 10+ cast hashed لو مُعرف في $casts)
        $otpable->password = $newPassword;
        $otpable->save();

        $otp->used_at = now();
        $otp->save();

        // (اختياري) امسح كل التوكنات الحالية للمستخدم
        if (method_exists($otpable, 'tokens')) {
            $otpable->tokens()->delete();
        }

        return $otpable;
    }

    /*** --------- Resolvers --------- ***/

    /**
     * حدد المستلم (otpable + destination) حسب channel و user_type
     * - guest reset: يفضل تمرير user_type علشان نتجنب تضارب الإيميل بين موديلات متعددة
     * - authenticated: هنستخدم $params['user'] مباشرة
     */
    protected function resolveOtpRecipient(array $params): array
    {
        $channel  = $params['channel'];
        $purpose  = $params['purpose'] ?? 'reset';
        $user     = $params['user'] ?? null; // Authenticatable|Model|null
        $userType = $params['user_type'] ?? null; // alias في config

        // لو Authenticated: استخدم نفس المستخدم
        if ($user) {
            if ($channel === 'email') {
                $email = $user->email ?? null;
                if (!$email) throw ValidationException::withMessages(['email' => [__('Email is required.')]]);
                return [$user, $email];
            }
            // whatsapp
            $phone = $params['phone'] ?? null;
            if (!$phone && method_exists($user, 'phones')) {
                $primary = $user->phones()->primary()->first();
                $phone = $primary?->e164 ?: $primary?->number;
            }
            if (!$phone) {
                throw ValidationException::withMessages(['phone' => [__('Phone is required for WhatsApp.')]]);
            }
            $region = config('auth_otp.whatsapp.default_region', 'EG');
            $e164   = PhoneNormalizer::toE164($phone, $region) ?? $phone;
            return [$user, $e164];
        }

        // Guest (reset/…): لازم user_type لتحديد الموديل المستهدف
        $modelClass = $this->resolveUserClass($userType);
        if ($channel === 'email') {
            $email = $params['email'] ?? null;
            if (!$email) throw ValidationException::withMessages(['email' => [__('Email is required.')]]);
            $user = $this->findByEmail($email, $modelClass, $userType);
            if (!$user && $purpose === 'reset') {
                throw ValidationException::withMessages(['email' => [__('No account with this email.')]]);
            }
            return [$user, $email];
        }

        // whatsapp
        $phone = $params['phone'] ?? null;
        if (!$phone) throw ValidationException::withMessages(['phone' => [__('Phone is required for WhatsApp.')]]);
        $region = config('auth_otp.whatsapp.default_region', 'EG');
        $e164   = PhoneNormalizer::toE164($phone, $region) ?? $phone;
        $user   = $this->findByPhone($e164, $modelClass);
        if (!$user && $purpose === 'reset') {
            throw ValidationException::withMessages(['phone' => [__('No account with this phone.')]]);
        }
        return [$user, $e164];
    }

    protected function resolveUserClass(?string $alias): ?string
    {
        if (!$alias) return null;
        $map = config('auth_otp.user_types', []);
        $cls = $map[$alias] ?? null;
        if (!$cls) {
            throw ValidationException::withMessages(['user_type' => [__('Unsupported user type.')]]);
        }
        return $cls;
    }

    protected function findByEmail(string $email, ?string $modelClass, ?string $userType = null): ?Model
    {
        if (!$modelClass) return null;
        /** @var \Illuminate\Database\Eloquent\Builder $q */
        $q = $modelClass::query();
        
        // If we're looking for an Employee, filter by type if userType is provided
        if ($modelClass === \App\Models\Employee::class && $userType) {
            return $q->where('email', $email)
                    ->where('type', $userType)
                    ->whereNull('deleted_at')
                    ->first();
        }
        
        return $q->where('email', $email)->whereNull('deleted_at')->first();
    }

    protected function findByPhone(string $e164OrNumber, ?string $modelClass): ?Model
    {
        if (!$modelClass) return null;
        /** @var \Illuminate\Database\Eloquent\Builder $q */
        $q = $modelClass::query();
        // بافتراض الموديلات بتستخدم Trait HasPhones وعلاقة morphMany phones()
        return $q->whereHas('phones', function ($w) use ($e164OrNumber) {
            $w->where('e164', $e164OrNumber)->orWhere('number', $e164OrNumber);
        })->whereNull('deleted_at')->first();
    }

    protected function findByDestination(string $channel, string $dest, ?string $modelClass): ?Model
    {
        return $channel === 'email'
            ? $this->findByEmail($dest, $modelClass)
            : $this->findByPhone($dest, $modelClass);
    }

    protected function getOtpMessage(string $code, string $purpose, int $ttl): string
    {
        $messages = [
            'forget_password' => __('Your password reset code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl]),
            'reset_password' => __('Your password reset verification code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl]),
            'change_password' => __('Your password change verification code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl])
        ];

        return $messages[$purpose] ?? __('Your verification code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl]);
    }
}
