<?php

namespace App\Services\V1\Delete;

use App\Models\Customer;
use App\Models\ProductSerial;
use App\Models\SalesOrder;

class CustomerDeletionService
{
    public function canDelete(Customer $customer): bool
    {
        // Check if customer has equipment (ProductSerial)
        if ($customer->productSerials()->exists()) {
            return false;
        }

        // Check if customer has maintenance tickets
        if ($customer->tickets()->exists()) {
            return false;
        }

        // Check if customer has sales orders
        if (SalesOrder::where('customer_id', $customer->id)->exists()) {
            return false;
        }

        return true;
    }

    public function getDeletionErrors(Customer $customer): array
    {
        $errors = [];

        if ($customer->productSerials()->exists()) {
            $errors[] = 'العميل مرتبط بمعدات';
        }

        if ($customer->tickets()->exists()) {
            $errors[] = 'العميل له طلبات صيانة';
        }

        if (SalesOrder::where('customer_id', $customer->id)->exists()) {
            $errors[] = 'العميل له طلبات مبيعات';
        }

        return $errors;
    }
}
