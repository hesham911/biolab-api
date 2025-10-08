<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class BranchPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any branches.
     */
    public function viewAny(User $user): bool
    {
        // Allow super admin and branch admin to view branches
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can view the branch.
     */
    public function view(User $user, Branch $branch): bool
    {
        // Super admin can view all branches
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can view their assigned branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($branch->id);
        }

        return false;
    }

    /**
     * Determine whether the user can create branches.
     */
    public function create(User $user): bool
    {
        // Only super admin can create branches
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }

    /**
     * Determine whether the user can update the branch.
     */
    public function update(User $user, Branch $branch): bool
    {
        // Super admin can update all branches
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can update their assigned branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($branch->id);
        }

        return false;
    }

    /**
     * Determine whether the user can delete the branch.
     */
    public function delete(User $user, Branch $branch): bool
    {
        // Only super admin can delete branches
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }
}
