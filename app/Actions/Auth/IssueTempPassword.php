<?php

// app/Actions/Auth/IssueTempPassword.php
namespace App\Actions\Auth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Notifications\V1\Auth\TempPasswordNotification;

class IssueTempPassword
{
    /**
     * @param  Model  $userLike    أي موديل عنده بريد ويستقبل إشعارات (Notifiable)
     * @param  string|null $subject تخصيص عنوان الإيميل
     * @param  string|null $bladeView تخصيص الـ view لو عايز HTML كامل
     * @param  array $extra        أي بيانات إضافية للـ view
     * @param  int $length         طول الباسورد المؤقت
     * @return array{ok:bool, plain:string|null}
     */
    public function __invoke(
        Model $userLike,
        ?string $subject = null,
        ?string $bladeView = null,
        array $extra = [],
        int $length = 8
    ): array {
        $plain = Str::random($length);

        return DB::transaction(function () use ($userLike, $plain, $subject, $bladeView, $extra) {
            $userLike->forceFill(['password' => Hash::make($plain)])->save();

                $userLike->notify(new TempPasswordNotification(
                plainPassword: $plain,
                subject: $subject,
                bladeView: $bladeView,
                extra: $extra
            ));

            return ['ok' => true, 'plain' => $plain];
        });
    }
}
