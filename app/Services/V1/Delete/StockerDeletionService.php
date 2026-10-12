<?php

namespace App\Services\V1\Delete;

use App\Models\Stocker;

class StockerDeletionService
{
    public function __construct(
        private readonly EmployeeDeletionService $employeeDeletionService,
    ) {}

    public function canDelete(Stocker $stocker): array
    {
        $errors = [];

        // Check if stocker has sales orders
        if (\App\Models\SalesOrder::where('stocker_id', $stocker->id)->exists()) {
            $errors[] = 'مسؤول المخازن مرتبط بطلبات مبيعات';
        }

        return $errors;
    }

    public function delete(Stocker $stocker): bool
    {
        $errors = $this->canDelete($stocker);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        // Delete the associated employee login record if one exists
        if ($stocker->employee) {
            $this->employeeDeletionService->delete($stocker->employee);
        }

        // Soft delete the stocker
        return $stocker->delete();
    }
}
