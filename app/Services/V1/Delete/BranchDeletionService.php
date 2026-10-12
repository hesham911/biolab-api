<?php

namespace App\Services\V1\Delete;

use App\Models\Branch;

class BranchDeletionService
{
    public function canDelete(Branch $branch): bool
    {
        // Check if branch is linked to engineers (via branchables)
        if ($branch->engineers()->exists()) {
            return false;
        }

        // Check if branch is linked to customers (via branch_customer)
        if ($branch->customers()->exists()) {
            return false;
        }

        // Check if branch has maintenance tickets
        if ($branch->tickets()->exists()) {
            return false;
        }

        // Check if branch has sales orders
        if ($branch->salesOrders()->exists()) {
            return false;
        }

        // Equipment is kept out of an invalid state: `product_serials.branch_id`
        // is never nulled by a soft delete, so a deleted branch would leave
        // live equipment pointing at a branch the dashboard no longer lists.
        if ($branch->productSerials()->exists()) {
            return false;
        }

        return true;
    }

    public function getDeletionErrors(Branch $branch): array
    {
        $errors = [];

        if ($branch->engineers()->exists()) {
            $errors[] = 'الفرع مرتبط بمهندسين';
        }

        if ($branch->customers()->exists()) {
            $errors[] = 'الفرع مرتبط بعملاء';
        }

        if ($branch->tickets()->exists()) {
            $errors[] = 'الفرع له طلبات صيانة';
        }

        if ($branch->salesOrders()->exists()) {
            $errors[] = 'الفرع له طلبات مبيعات';
        }

        if ($branch->productSerials()->exists()) {
            $errors[] = 'الفرع مرتبط بمعدات';
        }

        return $errors;
    }
}
