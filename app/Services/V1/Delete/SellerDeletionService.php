<?php

namespace App\Services\V1\Delete;

use App\Models\Seller;

class SellerDeletionService
{
    public function __construct(
        private readonly UserDeletionService $userDeletionService,
    ) {}

    public function canDelete(Seller $seller): array
    {
        $errors = [];

        // Check if seller has sales orders
        if (\App\Models\SalesOrder::where('seller_id', $seller->id)->exists()) {
            $errors[] = 'البائع مرتبط بطلبات مبيعات';
        }

        return $errors;
    }

    public function delete(Seller $seller): bool
    {
        $errors = $this->canDelete($seller);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        // Delete the associated user (employee) if exists
        if ($seller->employee) {
            $this->userDeletionService->delete($seller->employee);
        }

        // Soft delete the seller
        return $seller->delete();
    }
}
