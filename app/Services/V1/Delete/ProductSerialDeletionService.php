<?php

namespace App\Services\V1\Delete;

use App\Models\ProductSerial;
use App\Models\SalesOrder;

class ProductSerialDeletionService
{
    public function canDelete(ProductSerial $productSerial): bool
    {
        // Check if equipment is linked to a customer (organization_id)
        if ($productSerial->organization_id !== null) {
            return false;
        }

        // Check if equipment has maintenance tickets
        if ($productSerial->tickets()->exists()) {
            return false;
        }

        // Check if equipment is linked to sales orders (if there's a relationship)
        // Note: SalesOrder doesn't have product_serial_id, so we skip this check

        return true;
    }

    public function getDeletionErrors(ProductSerial $productSerial): array
    {
        $errors = [];

        if ($productSerial->organization_id !== null) {
            $errors[] = 'المعدة مرتبطة بعميل';
        }

        if ($productSerial->tickets()->exists()) {
            $errors[] = 'المعدة مرتبطة بطلبات صيانة';
        }

        return $errors;
    }
}
