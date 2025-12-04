<?php

// app/Services/PhoneNormalizer.php

namespace App\Services\V1\Phone;

use Illuminate\Support\Facades\Log;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class PhoneNormalizer
{
    public static function toE164(string $number, ?string $region = null): ?string
    {
        $util = PhoneNumberUtil::getInstance();
        $region = $region ?: config('phones.default_country', 'YE');

        try {
            $proto = $util->parse($number, $region);

            if ($util->isValidNumber($proto)) {
                return $util->format($proto, PhoneNumberFormat::E164);
            }

            // Logging للتحقق من المشكلة
            Log::warning('PhoneNormalizer: Invalid number', [
                'number' => $number,
                'region' => $region,
            ]);
        } catch (NumberParseException $e) {
            Log::error('error form PhoneNormalizer', [
                'error' => $e->getMessage(),
                'number' => $number,
                'region' => $region,
            ]);
        }

        return null;
    }
}
