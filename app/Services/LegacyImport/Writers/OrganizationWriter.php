<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\Branch;
use App\Models\Organization;

class OrganizationWriter
{
    /**
     * Create a new organization
     */
    public function create(array $payload): Organization
    {
        return Organization::create($payload);
    }

    /**
     * Create head branch for an organization
     */
    public function createHeadBranch(array $payload): Branch
    {
        return Branch::create($payload);
    }

    /**
     * Update organization by ID
     */
    public function update(int $id, array $payload): bool
    {
        return Organization::where('id', $id)->update($payload);
    }
}

