<?php

namespace App\Policies;

use App\Models\TicketVisit;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TicketVisitPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any ticket visits.
     */
    public function viewAny(User $user): bool
    {
        // Allow super admin, branch admin, and engineer to view ticket visits
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin', 'engineer']);
    }

    /**
     * Determine whether the user can view the ticket visit.
     */
    public function view(User $user, TicketVisit $visit): bool
    {
        // Super admin can view all visits
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can view visits for their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($visit->ticket->assigned_branch_id);
        }

        // Engineer can view their own visits
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can create ticket visits.
     */
    public function create(User $user): bool
    {
        // Only engineers can create visits
        return $user->hasRole('engineer');
    }

    /**
     * Determine whether the user can update the ticket visit.
     */
    public function update(User $user, TicketVisit $visit): bool
    {
        // Super admin can update all visits
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can update visits for their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($visit->ticket->assigned_branch_id);
        }

        // Engineer can update their own visits
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the ticket visit.
     */
    public function delete(User $user, TicketVisit $visit): bool
    {
        // Only super admin can delete visits
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }
}
