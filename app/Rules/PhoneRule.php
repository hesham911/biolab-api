<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class PhoneRule implements Rule
{
    public function __construct(
        protected bool $requirePrimary = false // true = لازم رقم أساسي واحد بالضبط
    ) {}

    protected string $message = 'Invalid phones payload.';

    public function passes($attribute, $value): bool
    {
        if ($value === null) return true;               // nullable
        if (!is_array($value) || empty($value)) {
            $this->message = trans('phones.validation.list_required');
            return false;
        }

        $seen = [];
        $primaryCount = 0;

        foreach ($value as $i => $p) {
            if (!is_array($p)) {
                $this->message = trans('phones.validation.list_invalid_item');
                return false;
            }

            // رقم مطلوب لكل عنصر (لو القائمة موجودة)
            $num = trim((string)($p['number'] ?? ''));
            if ($num === '') {
                $this->message = trans('phones.validation.number_required');
                return false;
            }

            // منع التكرار (نطبع الرقم بإزالة المسافات والرموز)
            $key = preg_replace('/\D+/', '', $num);
            if ($key === '') $key = mb_strtolower($num);
            if (in_array($key, $seen, true)) {
                $this->message = trans('phones.validation.numbers_distinct');
                return false;
            }
            $seen[] = $key;

            if (!empty($p['is_primary'])) $primaryCount++;
        }

        if ($this->requirePrimary && $primaryCount !== 1) {
            $this->message = $primaryCount === 0
                ? trans('phones.validation.primary_required')
                : trans('phones.validation.primary_unique');
            return false;
        }

        if (!$this->requirePrimary && $primaryCount > 1) {
            $this->message = trans('phones.validation.primary_unique');
            return false;
        }

        return true;
    }

    public function message(): string
    {
        return $this->message;
    }
}
