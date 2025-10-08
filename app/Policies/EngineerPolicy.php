<?php

namespace App\Policies;

use App\Models\Engineer;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EngineerPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any engineers.
     */
    public function viewAny(User $user): bool
    {
        // Allow super admin and branch admin to view engineers
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can view the engineer.
     */
    public function view(User $user, Engineer $engineer): bool
    {
        // Super admin can view all engineers
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can view engineers from their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            $engineerBranchIds = $engineer->branches()->pluck('branch_id');
            return $userBranchIds->intersect($engineerBranchIds)->isNotEmpty();
        }

        return false;
    }

    /**
     * Determine whether the user can create engineers.
     */
    public function create(User $user): bool
    {
        // Only super admin and branch admin can create engineers
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can update the engineer.
     */
    public function update(User $user, Engineer $engineer): bool
    {
        // Super admin can update all engineers
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can update engineers from their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            $engineerBranchIds = $engineer->branches()->pluck('branch_id');
            return $userBranchIds->intersect($engineerBranchIds)->isNotEmpty();
        }

        return false;
    }

    /**
     * Determine whether the user can delete the engineer.
     */
    public function delete(User $user, Engineer $engineer): bool
    {
        // Only super admin can delete engineers
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }
}
