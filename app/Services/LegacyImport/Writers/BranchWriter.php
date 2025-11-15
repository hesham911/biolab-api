<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\Branch;

class BranchWriter
{
    /**
     * Create a new branch
     * 
     * If $payload contains 'id', we'll insert with that specific ID (for legacy import).
     * Otherwise, normal creation with auto-increment.
     */
    public function create(array $payload): Branch
    {
        // If we have a specific ID (from legacy import), use insert + find
        if (isset($payload['id']) && $payload['id']) {
            $id = $payload['id'];
            
            // Check if branch with this ID already exists
            $existing = Branch::find($id);
            if ($existing) {
                // Update existing branch instead of creating new one
                $updateData = $payload;
                unset($updateData['id']); // Remove ID from update data
                $updateData['updated_at'] = now();
                
                $existing->update($updateData);
                return $existing->fresh();
            }
            
            // Add timestamps if not present
            if (!isset($payload['created_at'])) {
                $payload['created_at'] = now();
            }
            if (!isset($payload['updated_at'])) {
                $payload['updated_at'] = now();
            }
            
            // Use DB::table to force insert with specific ID
            \DB::table('branches')->insert($payload);
            
            // Return the created model
            return Branch::findOrFail($id);
        }
        
        // Normal creation without ID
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

