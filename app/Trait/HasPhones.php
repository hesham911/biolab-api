<?php

// app/Models/Concerns/HasPhones.php
namespace App\Trait;

use App\Models\Phone;

trait HasPhones
{
    public function phones() {
        return $this->morphMany(Phone::class, 'phoneable')->orderByDesc('is_primary')->orderBy('id');
    }

    public function primaryPhone() {
        return $this->morphOne(Phone::class, 'phoneable')->where('is_primary', true);
    }

    public function setPrimaryPhone(Phone|string $phone, ?string $countryCode = null, string $type='mobile'): Phone
    {
        // فضّل استخدام e164 بعد التطبيع
        if (is_string($phone)) {
            $phone = $this->phones()->create([
                'number'       => $phone,
                'country_code' => $countryCode,
                'type'         => $type,
            ]);
        }
        // إلغاء تعيين الأساسي القديم
        $this->phones()->update(['is_primary' => false]);
        // تعيين الحالي كأساسي
        $phone->update(['is_primary' => true]);

        return $phone->fresh();
    }
}
