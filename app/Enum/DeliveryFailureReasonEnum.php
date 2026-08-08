<?php

namespace App\Enum;

enum DeliveryFailureReasonEnum: string
{
    case CustomerUnavailable = 'customer_unavailable';
    case CustomerRefused = 'customer_refused';
    case WrongAddress = 'wrong_address';
    case Unreachable = 'unreachable';
    case Other = 'other';

    /**
     * Stable codes only. Labels are resolved through the translation files so
     * the database never stores a localized string.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return trans('sales_orders.delivery_failure_reason.'.$this->value);
    }
}
