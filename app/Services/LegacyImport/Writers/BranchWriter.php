<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\Branch;

class BranchWriter
{
    /**
     * Create a new branch
     */
    public function create(array $payload): Branch
    {
        return Branch::create($payload);
    }

    /**
     * Update branch by ID
     */
    public function update(int $id, array $payload): bool
    {
        return Branch::where('id', $id)->update($payload);
    }

    /**
     * Find branch by organization and name
     */
    public function findByOrgAndName(int $orgId, string $nameAr): ?Branch
    {
        return Branch::where('organization_id', $orgId)
            ->where('name_ar', $nameAr)
            ->first();
    }
}

