<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\OrganizationType;

class OrgTypeWriter
{
    /**
     * Upsert organization type by code
     */
    public function upsertByCode(string $code, array $payload): OrganizationType
    {
        return OrganizationType::updateOrCreate(
            ['code' => $code],
            $payload
        );
    }

    /**
     * Find organization type by legacy code
     */
    public function findByCode(string $code): ?OrganizationType
    {
        return OrganizationType::where('code', $code)->first();
    }
}

