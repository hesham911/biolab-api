<?php

namespace App\Services\V1\Auth\Otp;

use App\Models\Employee;
use App\Models\Otp;
use App\Models\Phone;
use App\Notifications\V1\Auth\OtpCodeNotification;
use App\Services\V1\Phone\PhoneNormalizer;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public function __construct(protected WhatsappSender $wa) {}

    protected function ttl(): int { return (int) config('auth_otp.ttl_minutes', 10); }
    protected function maxAttempts(): int { return (int) config('auth_otp.max_attempts', 5); }
    protected function cooldown(): int { return (int) config('auth_otp.resend_cooldown_seconds', 60); }


    public function request(array $params): string
    {
        $channel  = $params['channel'] ?? null;
        $purpose  = $params['purpose'] ?? 'forgot_password';
        $ttl      = $this->ttl();

        if (!in_array($channel, ['email','whatsapp'], true)) {
            throw ValidationException::withMessages(['channel' => [__('Invalid channel.')]]);
        }

        if (!in_array($purpose, ['forgot_password','change_password'], true)) {
            throw ValidationException::withMessages(['purpose' => [__('Invalid purpose.')]]);
        }

        Log::info('OTP.request.start', [
            'channel' => $channel,
            'purpose' => $purpose,
            'ip'      => request()->ip(),
        ]);

        // 1) Resolve employee + destination (raw + normalized)
        [$employee, $destRaw, $destNorm] = $this->resolveEmployeeAndDestination($params);

        Log::info('OTP.request.resolved', [
            'channel'      => $channel,
            'purpose'      => $purpose,
            'dest_raw'     => $destRaw,
            'dest_norm'    => $destNorm,
            'employee_id'  => $employee?->id,
        ]);

        // 2) Enforce cooldown on destination_normalized + purpose
        $last = Otp::query()
            ->where('destination_normalized', $destNorm)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->latest('id')->first();

        if ($last && $last->created_at->gt(now()->subSeconds($this->cooldown()))) {
            Log::warning('OTP.request.cooldown_block', [
                'dest_norm' => $destNorm,
                'purpose'   => $purpose,
                'last_id'   => $last->id,
                'seconds'   => $this->cooldown(),
            ]);
            throw ValidationException::withMessages([
                'channel' => [__('Wait before requesting another code.')],
            ]);
        }

        // 3) Generate code and session token
        $code = (string) random_int(100000, 999999);
        $sessionToken = Str::random(64);

        $otp = Otp::create([
            'employee_id'            => $employee?->id,
            'channel'                => $channel,
            'destination'            => $destRaw,
            'destination_normalized' => $destNorm,
            'purpose'                => $purpose,
            'code_hash'              => Hash::make($code),
            'expires_at'             => now()->addMinutes($ttl),
            'session_token'          => $sessionToken,
            'ip'                     => request()->ip(),
            'user_agent'             => (string) request()->userAgent(),
        ]);

        Log::info('OTP.request.created', [
            'otp_id'      => $otp->id,
            'employee_id' => $employee?->id,
            'channel'     => $channel,
            'purpose'     => $purpose,
        ]);

        // 4) Send only if employee exists (no account existence disclosure)
        if ($employee) {
            if ($channel === 'email') {
                Log::info('OTP.request.sending_email', [
                    'otp_id'   => $otp->id,
                    'to'       => $destNorm,
                    'purpose'  => $purpose,
                    'ttl'      => $ttl,
                ]);
                $employee->notify(new OtpCodeNotification($code, $purpose, $ttl));
            } else {
                $msg = $this->getOtpMessage($code, $purpose, $ttl);
                Log::info('OTP.request.sending_whatsapp', [
                    'otp_id'   => $otp->id,
                    'to'       => $destNorm,
                    'purpose'  => $purpose,
                    'ttl'      => $ttl,
                    'provider' => config('auth_otp.whatsapp.provider'),
                ]);
                $this->wa->sendPlain($destNorm, $msg);
            }
        }
        else {
            Log::info('OTP.request.not_sent_no_employee', [
                'otp_id'   => $otp->id,
                'dest_raw' => $destRaw,
                'dest_norm'=> $destNorm,
                'reason'   => 'No employee resolved (privacy-preserving)',
            ]);
        }

        return $sessionToken;
    }

    /**
     * Verify OTP code and rotate session token
     */
    public function verify(array $params): string
    {
        $channel = $params['channel'] ?? null;
        $purpose = $params['purpose'] ?? 'forgot_password';
        $code    = (string)($params['code'] ?? '');
        $sessionToken = $params['session_token'] ?? null;

        if (!in_array($channel, ['email','whatsapp'], true)) {
            throw ValidationException::withMessages(['channel' => [__('Invalid channel.')]]);
        }

        if (!in_array($purpose, ['forgot_password','change_password'], true)) {
            throw ValidationException::withMessages(['purpose' => [__('Invalid purpose.')]]);
        }

        if (!$sessionToken) {
            throw ValidationException::withMessages(['session_token' => [__('Session token is required.')]]);
        }

        /** @var Otp|null $otp */
        $otp = Otp::query()
            ->where('session_token', $sessionToken)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->first();

        if (!$otp) {
            throw ValidationException::withMessages(['code' => [__('Code expired or invalid.')]]);
        }

        if ($otp->expires_at->lt(now())) {
            throw ValidationException::withMessages(['code' => [__('Code expired or invalid.')]]);
        }

        if ($otp->attempts >= $this->maxAttempts()) {
            throw ValidationException::withMessages(['code' => [__('Too many attempts. Request a new code.')]]);
        }

        $otp->increment('attempts');

        if (!Hash::check($code, $otp->code_hash)) {
            throw ValidationException::withMessages(['code' => [__('Invalid code.')]]);
        }

        // On success: mark as verified and rotate session_token
        $otp->verified_at   = now();
        $otp->session_token = Str::random(64);
        $otp->save();

        Log::info('OTP.verify.success', [
            'otp_id'   => $otp->id,
            'purpose'  => $purpose,
        ]);

        return $otp->session_token;
    }

    /**
     * Change password using verified OTP token
     */
    public function changePasswordWithToken(string $sessionToken, string $newPassword): Employee
    {
        /** @var Otp|null $otp */
        $otp = Otp::query()
            ->where('session_token', $sessionToken)
            ->whereNull('used_at')
            ->first();

        if (!$otp || !$otp->verified_at || $otp->expires_at->lt(now())) {
            throw ValidationException::withMessages(['token' => [__('OTP session invalid or expired.')]]);
        }

        if (!$otp->employee_id) {
            throw ValidationException::withMessages(['token' => [__('Employee not found.')]]);
        }

        $employee = Employee::find($otp->employee_id);

        if (!$employee) {
            throw ValidationException::withMessages(['token' => [__('Employee not found.')]]);
        }

        // Update password (Laravel hashed cast will handle hashing)
        $employee->password = $newPassword;
        $employee->save();

        $otp->used_at = now();
        $otp->save();

        // Revoke all existing tokens for security
        if (method_exists($employee, 'tokens')) {
            $employee->tokens()->delete();
        }

        return $employee;
    }

    /*** --------- Resolvers --------- ***/

    /**
     * Resolve Employee and destination (raw + normalized) without user_type
     * Returns: [Employee|null, destRaw, destNormalized]
     */
    protected function resolveEmployeeAndDestination(array $params): array
    {
        $channel = $params['channel'] ?? null;
        $user    = $params['user'] ?? null; // Authenticated Employee or null

        if ($channel === 'email') {
            // For authenticated users
            if ($user instanceof Employee) {
                $raw = trim((string)($user->email ?? ''));
                $norm = mb_strtolower($raw);
                if (!$norm) {
                    throw ValidationException::withMessages(['email' => [__('Email is required.')]]);
                }
                Log::info('OTP.resolve.email.auth', ['raw' => $raw, 'norm' => $norm, 'employee_id' => $user->id]);
                return [$user, $raw, $norm];
            }

            // For guest users
            $raw = trim((string)($params['email'] ?? ''));
            if ($raw === '') {
                throw ValidationException::withMessages(['email' => [__('Email is required.')]]);
            }
            $norm = mb_strtolower($raw);
            $employee = Employee::whereRaw('LOWER(email) = ?', [$norm])->first();
            Log::info('OTP.resolve.email.guest', ['raw' => $raw, 'norm' => $norm, 'employee_id' => $employee?->id]);
            return [$employee, $raw, $norm];
        }

        // WhatsApp flow
        $region = config('auth_otp.whatsapp.default_region', 'EG');

        // For authenticated users
        if ($user instanceof Employee) {
            if (!$user->employable) {
                throw ValidationException::withMessages(['phone' => [__('Phone is required.')]]);
            }

            $phone = $user->employable->phones()->primary()->first() 
                  ?? $user->employable->phones()->first();

            if (!$phone) {
                throw ValidationException::withMessages(['phone' => [__('Phone is required.')]]);
            }

            $raw = $phone->e164 ?? $phone->number;
            $norm = PhoneNormalizer::toE164($raw, $region) ?? $raw;
            Log::info('OTP.resolve.wa.auth', ['raw' => $raw, 'norm' => $norm, 'employee_id' => $user->id]);
            return [$user, $raw, $norm];
        }

        // For guest users - resolve via phone join
        $raw = trim((string)($params['phone'] ?? ''));
        if ($raw === '') {
            throw ValidationException::withMessages(['phone' => [__('Phone is required.')]]);
        }

        $norm = PhoneNormalizer::toE164($raw, $region) ?? $raw;
        // حاول اشتقاق الشكل المحلي للرقم (مثال مصر EG: +20XXXXXXXXXX -> 0XXXXXXXXXX)
        $local = null;
        if ($region === 'EG' && str_starts_with($norm, '+20')) {
            $local = '0' . substr($norm, 3);
        }
        Log::info('OTP.resolve.wa.guest.input', ['raw' => $raw, 'norm' => $norm, 'local' => $local]);

        // Search from phones side first, then resolve to employee via phoneable->employee
        $phones = Phone::query()
            ->whereNull('deleted_at')
            ->where(function ($q) use ($norm, $raw, $local) {
                $q->where('e164', $norm)
                  ->orWhere('number', $norm)
                  ->orWhere('number', $raw);
                if ($local) {
                    $q->orWhere('number', $local);
                }
            })
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        if ($phones->isEmpty()) {
            Log::info('OTP.resolve.wa.guest.no_phone_match', ['raw' => $raw, 'norm' => $norm]);
            // No account exists - do not disclose
            return [null, $raw, $norm];
        }

        // Collect candidate employees from matched phones
        $candidateEmployees = [];
        $hasPrimary = false;
        foreach ($phones as $phone) {
            $phoneable = $phone->phoneable;
            if ($phoneable && method_exists($phoneable, 'employee')) {
                $emp = $phoneable->employee;
                if ($emp) {
                    $candidateEmployees[$emp->getKey()] = ['employee' => $emp, 'is_primary' => (bool) $phone->is_primary];
                    if ($phone->is_primary) $hasPrimary = true;
                }
            }
        }

        if (empty($candidateEmployees)) {
            Log::info('OTP.resolve.wa.guest.no_employee_bound', ['raw' => $raw, 'norm' => $norm, 'phones_found' => $phones->count()]);
            // No employee bound to this phoneable (do not disclose)
            return [null, $raw, $norm];
        }

        // If multiple employees share the same phone and there's no single primary, ask to use email
        if (count($candidateEmployees) > 1 && !$hasPrimary) {
            Log::warning('OTP.resolve.wa.guest.ambiguous_multiple', ['raw' => $raw, 'norm' => $norm, 'employees' => array_keys($candidateEmployees)]);
            throw ValidationException::withMessages([
                'phone' => [__('Unable to proceed with this phone. Please use email to recover your account.')],
            ]);
        }

        // Prefer primary phone's employee, otherwise first
        $employee = null;
        foreach ($candidateEmployees as $entry) {
            if ($entry['is_primary']) { $employee = $entry['employee']; break; }
            if (!$employee) $employee = $entry['employee'];
        }
        Log::info('OTP.resolve.wa.guest.resolved_employee', ['raw' => $raw, 'norm' => $norm, 'employee_id' => $employee?->id]);
        return [$employee, $raw, $norm];
    }

    protected function getOtpMessage(string $code, string $purpose, int $ttl): string
    {
        $messages = [
            'forgot_password' => __('Your password reset code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl]),
            'change_password' => __('Your password change verification code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl])
        ];

        return $messages[$purpose] ?? __('Your verification code is: :code. This code will expire in :ttl minutes.', ['code' => $code, 'ttl' => $ttl]);
    }
}
