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
        // Allow super admin and branch admin to view product serials
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can view the product serial.
     */
    public function view(User $user, ProductSerial $productSerial): bool
    {
        // Super admin can view all product serials
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can view product serials for their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($productSerial->branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can create product serials.
     */
    public function create(User $user): bool
    {
        // Only super admin and branch admin can create product serials
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can update the product serial.
     */
    public function update(User $user, ProductSerial $productSerial): bool
    {
        // Super admin can update all product serials
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can update product serials for their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($productSerial->branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can delete the product serial.
     */
    public function delete(User $user, ProductSerial $productSerial): bool
    {
        // Only super admin can delete product serials
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }
}
