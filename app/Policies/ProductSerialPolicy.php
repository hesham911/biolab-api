<?php

namespace App\Policies;

use App\Models\ProductSerial;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProductSerialPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any product serials.
     */
    public function viewAny(User $user): bool
    {
        // User (admin) can view product serials
        return true;
    }

    /**
     * Determine whether the user can view the product serial.
     */
    public function view(User $user, ProductSerial $productSerial): bool
    {
        // If user has no branches, they can view all product serials (super admin)
        $userBranchIds = $user->branches()->pluck('id');
        if ($userBranchIds->isEmpty()) {
            return true;
        }
        
        // Otherwise, check if product serial belongs to user's branches
        return $userBranchIds->contains($productSerial->branch_id);
    }

    /**
     * Determine whether the user can create product serials.
     */
    public function create(User $user): bool
    {
        // User (admin) can create product serials
        return true;
    }

    /**
     * Determine whether the user can update the product serial.
     */
    public function update(User $user, ProductSerial $productSerial): bool
    {
        // If user has no branches, they can update all product serials (super admin)
        $userBranchIds = $user->branches()->pluck('id');
        if ($userBranchIds->isEmpty()) {
            return true;
        }
        
        // Otherwise, check if product serial belongs to user's branches
        return $userBranchIds->contains($productSerial->branch_id);
    }

    /**
     * Determine whether the user can delete the product serial.
     */
    public function delete(User $user, ProductSerial $productSerial): bool
    {
        // If user has no branches, they can delete all product serials (super admin)
        $userBranchIds = $user->branches()->pluck('id');
        if ($userBranchIds->isEmpty()) {
            return true;
        }
        
        // Otherwise, check if product serial belongs to user's branches
        return $userBranchIds->contains($productSerial->branch_id);
    }
}
