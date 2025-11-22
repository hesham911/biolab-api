<?php

namespace App\Services\V1\Auth;

use App\Models\Otp;
use App\Models\User;
use App\Notifications\V1\Auth\OtpCodeNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DashboardUserOtpService
{
    protected function ttl(): int
    {
        return (int) config('auth_otp.ttl_minutes', 10);
    }

    protected function maxAttempts(): int
    {
        return (int) config('auth_otp.max_attempts', 5);
    }

    protected function cooldown(): int
    {
        return (int) config('auth_otp.resend_cooldown_seconds', 60);
    }

    /**
     * Create an OTP entry for a dashboard User.
     *
     * - Guest flow: resolve by email
     * - Auth flow : use provided User instance
     *
     * @param  array{channel:string,purpose:string,email?:string,user?:User}  $params
     * @return array{operation:bool,sessionToken:?string}
     * @throws ValidationException
     */
    public function request(array $params): array
    {
        $channel = $params['channel'] ?? null;
        $purpose = $params['purpose'] ?? 'forgot_password';
        $ttl = $this->ttl();

        if (!in_array($channel, ['email'], true)) {
            throw ValidationException::withMessages([
                'channel' => [__('Invalid channel for dashboard users. Only email is supported.')],
            ]);
        }

        if (!in_array($purpose, ['forgot_password', 'change_password'], true)) {
            throw ValidationException::withMessages([
                'purpose' => [__('Invalid purpose.')],
            ]);
        }

        [$user, $destRaw, $destNorm] = $this->resolveUserAndDestination($params);

        if (!$user) {
            Log::warning('DashboardUserOtp.request.not_sent_no_user', [
                'dest_raw' => $destRaw,
                'dest_norm' => $destNorm,
                'reason' => 'No user resolved',
            ]);

            return ['operation' => false, 'sessionToken' => null];
        }

        $last = Otp::query()
            ->where('destination_normalized', $destNorm)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if ($last && $last->created_at->gt(now()->subSeconds($this->cooldown()))) {
            Log::warning('DashboardUserOtp.request.cooldown_block', [
                'dest_norm' => $destNorm,
                'purpose' => $purpose,
                'last_id' => $last->id,
                'seconds' => $this->cooldown(),
            ]);
            throw ValidationException::withMessages([
                'channel' => [__('Wait before requesting another code.')],
            ]);
        }

        $code = (string) random_int(100000, 999999);
        $sessionToken = Str::random(64);

        $otp = Otp::create([
            'user_id' => $user->id,
            'channel' => $channel,
            'destination' => $destRaw,
            'destination_normalized' => $destNorm,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttl),
            'session_token' => $sessionToken,
            'ip' => request()->ip(),
            'user_agent' => (string) request()->userAgent(),
        ]);

        $user->notify(new OtpCodeNotification($code, $purpose, $ttl));

        return ['operation' => (bool) $otp, 'sessionToken' => $sessionToken];
    }

    /**
     * Verify OTP code and rotate session token (shared with employee OTP rules).
     *
     * @param  array{channel:string,purpose:string,code:string,session_token:string}  $params
     * @return string new otp session token
     * @throws ValidationException
     */
    public function verify(array $params): string
    {
        $channel = $params['channel'] ?? null;
        $purpose = $params['purpose'] ?? 'forgot_password';
        $code = (string) ($params['code'] ?? '');
        $sessionToken = $params['session_token'] ?? null;

        if (!in_array($channel, ['email'], true)) {
            throw ValidationException::withMessages([
                'channel' => [__('Invalid channel for dashboard users. Only email is supported.')],
            ]);
        }

        if (!in_array($purpose, ['forgot_password', 'change_password'], true)) {
            throw ValidationException::withMessages([
                'purpose' => [__('Invalid purpose.')],
            ]);
        }

        if (!$sessionToken) {
            throw ValidationException::withMessages([
                'session_token' => [__('Session token is required.')],
            ]);
        }

        /** @var Otp|null $otp */
        $otp = Otp::query()
            ->where('session_token', $sessionToken)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->first();

        if (!$otp) {
            throw ValidationException::withMessages([
                'code' => [__('Code expired or invalid.')],
            ]);
        }

        if ($otp->expires_at->lt(now())) {
            throw ValidationException::withMessages([
                'code' => [__('Code expired or invalid.')],
            ]);
        }

        if ($otp->attempts >= $this->maxAttempts()) {
            throw ValidationException::withMessages([
                'code' => [__('Too many attempts. Request a new code.')],
            ]);
        }

        $otp->increment('attempts');

        if (!Hash::check($code, $otp->code_hash)) {
            throw ValidationException::withMessages([
                'code' => [__('Invalid code.')],
            ]);
        }

        $otp->verified_at = now();
        $otp->session_token = Str::random(64);
        $otp->save();

        return $otp->session_token;
    }

    /**
     * Change dashboard User password using verified OTP token.
     *
     * @throws ValidationException
     */
    public function changePasswordWithToken(string $sessionToken, string $newPassword): User
    {
        /** @var Otp|null $otp */
        $otp = Otp::query()
            ->where('session_token', $sessionToken)
            ->whereNull('used_at')
            ->first();

        if (!$otp || !$otp->verified_at || $otp->expires_at->lt(now())) {
            throw ValidationException::withMessages([
                'token' => [__('OTP session invalid or expired.')],
            ]);
        }

        if (!$otp->user_id) {
            throw ValidationException::withMessages([
                'token' => [__('User not found.')],
            ]);
        }

        $user = User::find($otp->user_id);

        if (!$user) {
            throw ValidationException::withMessages([
                'token' => [__('User not found.')],
            ]);
        }

        $user->password = $newPassword;
        $user->save();

        $otp->used_at = now();
        $otp->save();

        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }

        return $user;
    }

    /**
     * Resolve dashboard User and destination (raw + normalized).
     *
     * - If 'user' is provided → use its email (auth flow).
     * - Else → resolve by 'email' field (guest flow).
     *
     * @param  array{email?:string,user?:User}  $params
     * @return array{0:?User,1:string,2:string}
     * @throws ValidationException
     */
    protected function resolveUserAndDestination(array $params): array
    {
        // Authenticated flow: user object is provided
        if (($params['user'] ?? null) instanceof User) {
            /** @var User $user */
            $user = $params['user'];
            $raw = trim((string) ($user->email ?? ''));
            $norm = mb_strtolower($raw);

            if ($norm === '') {
                throw ValidationException::withMessages([
                    'email' => [__('Email is required.')],
                ]);
            }

            return [$user, $raw, $norm];
        }

        // Guest flow: resolve by email
        $raw = trim((string) ($params['email'] ?? ''));
        if ($raw === '') {
            throw ValidationException::withMessages([
                'email' => [__('Email is required.')],
            ]);
        }
        $norm = mb_strtolower($raw);
        $user = User::whereRaw('LOWER(email) = ?', [$norm])->first();

        return [$user, $raw, $norm];
    }
}


