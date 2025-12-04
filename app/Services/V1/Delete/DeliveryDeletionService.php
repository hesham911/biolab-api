<?php

namespace App\Services\V1\Delete;

use App\Models\Delivery;

class DeliveryDeletionService
{
    public function __construct(
        private readonly UserDeletionService $userDeletionService,
    ) {}

    public function canDelete(Delivery $delivery): array
    {
        $errors = [];

        // Check if delivery has sales orders
        if (\App\Models\SalesOrder::where('delivery_id', $delivery->id)->exists()) {
            $errors[] = 'موظف التوصيل مرتبط بطلبات مبيعات';
        }

        return $errors;
    }

    public function delete(Delivery $delivery): bool
    {
        $errors = $this->canDelete($delivery);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        // Delete the associated user (employee) if exists
        if ($delivery->employee) {
            $this->userDeletionService->delete($delivery->employee);
        }

        // Soft delete the delivery
        return $delivery->delete();
    }
}
