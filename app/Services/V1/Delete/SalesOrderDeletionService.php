<?php

namespace App\Services\V1\Delete;

use App\Models\SalesOrder;

class SalesOrderDeletionService
{
    public function canDelete(SalesOrder $salesOrder): bool
    {
        // According to the plan, sales orders can be deleted if:
        // - No report has been created (but there's no report system for sales orders currently)
        // - Not transferred to engineer (doesn't apply to sales orders)

        // For now, we'll allow deletion of sales orders
        // This can be extended later if needed
        return true;
    }

    public function getDeletionErrors(SalesOrder $salesOrder): array
    {
        $errors = [];

        // No restrictions for now
        // This can be extended later if needed

        return $errors;
    }
}
