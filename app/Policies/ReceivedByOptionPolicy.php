<?php

namespace App\Policies;

use App\Models\ReceivedByOption;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReceivedByOptionPolicy
{
    /**
     * Determine whether the user can view any received by options.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can view the received by option.
     */
    public function view(User $user, ReceivedByOption $receivedByOption): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can create received by options.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can update the received by option.
     */
    public function update(User $user, ReceivedByOption $receivedByOption): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin']);
    }

    /**
     * Determine whether the user can delete the received by option.
     */
    public function delete(User $user, ReceivedByOption $receivedByOption): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }

    /**
     * Determine whether the user can restore the received by option.
     */
    public function restore(User $user, ReceivedByOption $receivedByOption): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }

    /**
     * Determine whether the user can permanently delete the received by option.
     */
    public function forceDelete(User $user, ReceivedByOption $receivedByOption): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }
}