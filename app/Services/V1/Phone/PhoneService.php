<?php

// app/Services/PhoneService.php

namespace App\Services\V1\Phone;

use App\Models\Phone;
use App\Services\V1\Contracts\PhoneServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use libphonenumber\PhoneNumberUtil;

class PhoneService implements PhoneServiceInterface
{
    public function __construct(
        protected ?PhoneNormalizer $normalizer = null, // اختياري لو عامل Normalizer
    ) {}

    public function add(Model $phoneable, array $data): Phone
    {
        $payload = $this->prepare($data);

        return DB::transaction(function () use ($phoneable, $payload) {
            if (! empty($payload['is_primary'])) {
                $phoneable->phones()->update(['is_primary' => false]);
            }
            /** @var Phone $phone */
            $phone = $phoneable->phones()->create($payload);

            // لو ده أول رقم ومافيش is_primary متبعتتش، خلّيه أساسي
            if (! $payload['is_primary'] && ! $phoneable->phones()->where('is_primary', true)->exists()) {
                $phone->update(['is_primary' => true]);
            }

            return $phone->fresh();
        });
    }

    public function update(Phone $phone, array $data): Phone
    {
        $payload = $this->prepare($data, false);

        return DB::transaction(function () use ($phone, $payload) {
            if (array_key_exists('is_primary', $payload) && $payload['is_primary']) {
                $phone->phoneable->phones()->where('id', '!=', $phone->id)->update(['is_primary' => false]);
            }
            $phone->update($payload);

            return $phone->fresh();
        });
    }

    public function delete(Phone $phone): void
    {
        DB::transaction(function () use ($phone) {
            $owner = $phone->phoneable;
            $wasPrimary = (bool) $phone->is_primary;
            $phone->delete();

            // لو مسحت الأساسي، عيّن أقرب رقم آخر كأساسي (لو موجود)
            if ($wasPrimary) {
                $owner?->phones()->first()?->update(['is_primary' => true]);
            }
        });
    }

    public function setPrimary(Phone $phone): Phone
    {
        return DB::transaction(function () use ($phone) {
            $owner = $phone->phoneable;
            $owner->phones()->update(['is_primary' => false]);
            $phone->update(['is_primary' => true]);

            return $phone->fresh();
        });
    }

    public function addMany(Model $phoneable, array $phones): void
    {
        DB::transaction(function () use ($phoneable, $phones) {
            $hasPrimary = false;
            foreach ($phones as $data) {
                $payload = $this->prepare($data);
                if ($payload['is_primary'] ?? false) {
                    $hasPrimary = true;
                }
                $phoneable->phones()->create($payload);
            }
            // لو ولا واحد كان أساسي، خليه أول واحد
            if (! $hasPrimary) {
                $phoneable->phones()->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });
    }

    /** تجهيز البيانات + التطبيع إلى E.164 إن أمكن */
    protected function prepare(array $data, bool $isCreate = true): array
    {
        $payload = [
            'number' => $data['number'] ?? null,
            'country_code' => $data['country_code'] ?? null,
            'type' => in_array($data['type'] ?? 'mobile', config('phones.types'))
                ? $data['type']
                : 'mobile',
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ];

        // إذا كان الرقم فارغًا، لا نستمر
        if (empty($payload['number'])) {
            $payload['e164'] = $data['e164'] ?? null;

            return $payload;
        }

        // محاولة استخراج country_code من الرقم مباشرة إذا كان يبدأ بـ +
        if (empty($payload['country_code']) && str_starts_with(trim($payload['number']), '+')) {
            $extractedFromNumber = $this->extractCountryCodeFromNumber($payload['number']);
            if ($extractedFromNumber) {
                $payload['country_code'] = $extractedFromNumber;
            }
        }

        // تحويل country_code إلى region (مثل 'YE' أو 'EG') للاستخدام في toE164
        $region = $this->convertCountryCodeToRegion($payload['country_code']);

        // تطبيع الرقم إلى E.164
        if ($this->normalizer) {
            // استخدام static method لأن toE164 هو static
            $payload['e164'] = PhoneNormalizer::toE164($payload['number'], $region);

            // Logging للتحقق من المشكلة
            \Illuminate\Support\Facades\Log::info('PhoneService::prepare - after toE164', [
                'number' => $payload['number'],
                'region' => $region,
                'e164_result' => $payload['e164'],
                'country_code_before' => $payload['country_code'],
            ]);

            // استخراج country_code من الرقم المطبيع (دائمًا من e164 لضمان الدقة)
            if ($payload['e164']) {
                $extractedCountryCode = $this->extractCountryCodeFromE164($payload['e164']);
                if ($extractedCountryCode) {
                    $payload['country_code'] = $extractedCountryCode;
                }
            } else {
                \Illuminate\Support\Facades\Log::warning('PhoneNormalizer returned null', [
                    'number' => $payload['number'],
                    'region' => $region,
                    'country_code' => $payload['country_code'],
                ]);
            }
        } else {
            \Illuminate\Support\Facades\Log::warning('PhoneNormalizer is null in PhoneService', [
                'number' => $payload['number'],
                'region' => $region,
            ]);
            // إذا لم يكن normalizer موجودًا، حاول استخراج e164 من الرقم مباشرة
            $payload['e164'] = $data['e164'] ?? null;
            if (empty($payload['e164']) && str_starts_with(trim($payload['number']), '+')) {
                // إذا كان الرقم يبدأ بـ +، قد يكون بالفعل بصيغة E.164
                try {
                    $util = PhoneNumberUtil::getInstance();
                    $proto = $util->parse($payload['number'], null);
                    if ($util->isValidNumber($proto)) {
                        $payload['e164'] = $util->format($proto, \libphonenumber\PhoneNumberFormat::E164);
                        if (empty($payload['country_code'])) {
                            $payload['country_code'] = $this->extractCountryCodeFromE164($payload['e164']);
                        }
                    }
                } catch (\Exception $e) {
                    // تجاهل الأخطاء
                }
            }

            // استخراج country_code من e164 إذا كان موجودًا
            if ($payload['e164'] && empty($payload['country_code'])) {
                $payload['country_code'] = $this->extractCountryCodeFromE164($payload['e164']);
            }
        }

        return $payload;
    }

    /**
     * تحويل country_code إلى region code (مثل 'YE' أو 'EG')
     */
    protected function convertCountryCodeToRegion(?string $countryCode): ?string
    {
        if (empty($countryCode)) {
            return config('phones.default_country', 'YE');
        }

        $util = PhoneNumberUtil::getInstance();
        $ccVal = trim($countryCode);

        // لو كان رقم (رمز اتصال دولي مثل 967 أو +967)
        if (preg_match('/^\+?(\d+)$/', $ccVal, $matches)) {
            $code = (int) $matches[1];
            $region = $util->getRegionCodeForCountryCode($code);
            if ($region) {
                return $region;
            }
        }

        // لو كان region code مباشرة (مثل 'YE' أو 'EG')
        if (strlen($ccVal) === 2 && ctype_alpha($ccVal)) {
            return strtoupper($ccVal);
        }

        // دعم ISO 3166-1 alpha-3 (مثل 'YEM' -> 'YE')
        $alpha3ToAlpha2 = [
            'YEM' => 'YE', // اليمن
            'EGY' => 'EG', // مصر
            'SAU' => 'SA', // السعودية
            'ARE' => 'AE', // الإمارات
            'KWT' => 'KW', // الكويت
            'QAT' => 'QA', // قطر
            'BHR' => 'BH', // البحرين
            'OMN' => 'OM', // عمان
        ];

        $ccValUpper = strtoupper($ccVal);
        if (isset($alpha3ToAlpha2[$ccValUpper])) {
            return $alpha3ToAlpha2[$ccValUpper];
        }

        // افتراضي
        return config('phones.default_country', 'YE');
    }

    /**
     * استخراج country_code من رقم E.164
     */
    protected function extractCountryCodeFromE164(string $e164): ?string
    {
        try {
            $util = PhoneNumberUtil::getInstance();
            $proto = $util->parse($e164, null);
            $countryCode = $proto->getCountryCode();

            return $countryCode ? '+'.$countryCode : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * محاولة استخراج country_code من الرقم مباشرة (إذا كان يحتوي على +)
     */
    protected function extractCountryCodeFromNumber(string $number): ?string
    {
        $number = trim($number);

        // إذا كان الرقم يبدأ بـ +، حاول استخراج country code
        if (str_starts_with($number, '+')) {
            try {
                $util = PhoneNumberUtil::getInstance();
                $proto = $util->parse($number, null);
                $countryCode = $proto->getCountryCode();

                return $countryCode ? '+'.$countryCode : null;
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }
}
