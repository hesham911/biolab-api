<?php

namespace App\Enum;

enum InstrumentWorkingStatusEnum: int
{
    case NOT_WORKING = 0;      // لا يعمل
    case WORKING = 1;          // يعمل
    case UNDER_TEST = 2;       // تحت الاختبار

    public function label(): string
    {
        return match($this) {
            self::NOT_WORKING => 'No',
            self::WORKING => 'Yes',
            self::UNDER_TEST => 'Under Test',
        };
    }

    public function labelAr(): string
    {
        return match($this) {
            self::NOT_WORKING => 'لا',
            self::WORKING => 'نعم',
            self::UNDER_TEST => 'تحت الاختبار',
        };
    }
}

