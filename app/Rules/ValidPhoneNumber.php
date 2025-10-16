<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\DataAwareRule;
use libphonenumber\PhoneNumberUtil;
use libphonenumber\NumberParseException;

class ValidPhoneNumber implements Rule, DataAwareRule
{
    protected array $data = [];
    protected string $message = 'Invalid phone number.';

    public function __construct(
        protected ?string $countryCodeField = null,   // مثال: 'manager.phones.*.country_code'
        protected ?string $defaultRegion = null       // افتراضي من config إن لم يُمرّر
    ) {}

    public function setData($data)
    {
        $this->data = $data;
        return $this;
    }

    public function passes($attribute, $value): bool
    {
        $value = trim((string)$value);
        if ($value === '') return true; // لو الحقل اختياري واستخدمت required_with خارجياً

        $util = PhoneNumberUtil::getInstance();

        // استنتاج مسار country_code الموازي لو لم يمرَّر صراحة
        $countryField = $this->countryCodeField;
        if (!$countryField && str_ends_with($attribute, '.number')) {
            $countryField = substr($attribute, 0, -strlen('.number')).'.country_code';
        }

        $region = $this->defaultRegion ?: config('phones.default_country', 'EG');
        $ccVal = data_get($this->data, $countryField);

        if ($ccVal !== null && $ccVal !== '') {
            $ccVal = trim((string)$ccVal);
            // لو أرقام (رمز اتصال دولي) حوّله لإقليم
            if (preg_match('/^\d+$/', $ccVal)) {
                $code = (int)$ccVal;
                $reg = $util->getRegionCodeForCountryCode($code);
                if ($reg) $region = $reg;
            } else {
                $region = strtoupper($ccVal);
            }
        }

        try {
            $proto = $util->parse($value, $region);

            if (!$util->isValidNumber($proto)) {
                $this->message = trans('phones.validation.number_invalid');
                return false;
            }
            // لو حابب تتأكد من الطول/النوع… تقدر تضيف هنا
            // $e164 = $util->format($proto, PhoneNumberFormat::E164);
            return true;
        } catch (NumberParseException $e) {
            $this->message = trans('phones.validation.number_invalid');
            return false;
        }
    }

    public function message(): string
    {
        return $this->message;
    }
}
