<?php

namespace App\Services\V1\Delete;

use App\Models\Exhibition;

class ExhibitionDeletionService
{
    public function __construct(
        private readonly UserDeletionService $userDeletionService,
    ) {}

    public function canDelete(Exhibition $exhibition): array
    {
        $errors = [];

        // Check if exhibition has sales orders
        if (\App\Models\SalesOrder::where('exhibition_id', $exhibition->id)->exists()) {
            $errors[] = 'المعرض مرتبط بطلبات مبيعات';
        }

        return $errors;
    }

    public function delete(Exhibition $exhibition): bool
    {
        $errors = $this->canDelete($exhibition);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        // Delete the associated user (employee) if exists
        if ($exhibition->employee) {
            $this->userDeletionService->delete($exhibition->employee);
        }

        // Soft delete the exhibition
        return $exhibition->delete();
    }
}
