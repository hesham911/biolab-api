<?php

namespace App\Exceptions;

use App\Enum\ReceivedByCategoryEnum;
use RuntimeException;

class ReportCategoryNotConfiguredException extends RuntimeException
{
    public function __construct(public readonly ReceivedByCategoryEnum $category)
    {
        parent::__construct(
            "No received_by_options row has code '{$category->value}'. ".
            'Backfill the code column (see 2026_07_13_000001_add_code_to_received_by_options_table) before using this report.'
        );
    }
}
