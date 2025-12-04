<?php

namespace App\Services\V1\Delete;

use App\Models\Engineer;

class EngineerDeletionService
{
    public function __construct(
        private readonly UserDeletionService $userDeletionService,
    ) {}

    public function canDelete(Engineer $engineer): array
    {
        $errors = [];

        // Check if engineer has assigned tickets
        if ($engineer->tickets()->exists()) {
            $errors[] = 'المهندس مرتبط بطلبات صيانة';
        }

        // Check if engineer has visits
        if ($engineer->visits()->exists()) {
            $errors[] = 'المهندس مرتبط بزيارات صيانة';
        }

        return $errors;
    }

    public function delete(Engineer $engineer): bool
    {
        $errors = $this->canDelete($engineer);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        // Delete the associated user (employee) if exists
        if ($engineer->employee) {
            $this->userDeletionService->delete($engineer->employee);
        }

        // Soft delete the engineer
        return $engineer->delete();
    }
}
