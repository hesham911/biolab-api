<?php

namespace App\Services\V1\Delete;

use App\Models\Organization;
use App\Models\OrganizationType;

class OrganizationTypeDeletionService
{
    public function canDelete(OrganizationType $organizationType): bool
    {
        // Check if this type is linked to any organization (which has customers)
        $hasOrganizations = $organizationType->organizations()->exists();

        return ! $hasOrganizations;
    }

    public function getDeletionErrors(OrganizationType $organizationType): array
    {
        $errors = [];

        $hasOrganizations = $organizationType->organizations()->exists();

        if ($hasOrganizations) {
            $errors[] = 'نوع العميل مرتبط بعملاء';
        }

        return $errors;
    }
}
