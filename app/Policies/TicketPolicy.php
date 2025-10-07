<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TicketPolicy
{
    /**
     * Determine whether the user can view any tickets.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'super_admin', 'branch-admin', 'branch_admin', 'engineer', 'customer']);
    }

    /**
     * Determine whether the user can view the ticket.
     */
    public function view(User $user, Ticket $ticket): bool
    {
        // Super admin can view all tickets
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        // Branch admin can view tickets for their branches
        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        // Engineer can view assigned tickets
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $ticket->assigned_engineer_id === $engineer->id;
        }

        // Customer can view their own tickets
        if ($user->hasRole('customer')) {
            $customer = $user->employee?->employable;
            if (!$customer) return false;
            return $ticket->customer_id === $customer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can create tickets.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('customer');
    }

    /**
     * Determine whether the user can update the ticket.
     */
    public function update(User $user, Ticket $ticket): bool
    {
        // Only super admin and branch admin can update tickets
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can delete the ticket.
     */
    public function delete(User $user, Ticket $ticket): bool
    {
        // Only super admin can delete tickets
        return $user->hasRole('super-admin') || $user->hasRole('super_admin');
    }

    /**
     * Determine whether the user can assign the ticket.
     */
    public function assign(User $user, Ticket $ticket): bool
    {
        // Super admin and branch admin can assign tickets
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('branch_admin')) {
            // Branch admin can only assign tickets that are visible to their branches
            $userBranchIds = $user->branches()->pluck('branch_id');
            
            // If ticket is not assigned yet, check if customer belongs to user's branches
            if (!$ticket->assigned_branch_id) {
                $customerBranchIds = $ticket->customer->branches()->pluck('branch_id');
                return $userBranchIds->intersect($customerBranchIds)->isNotEmpty();
            }
            
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can transfer the ticket.
     */
    public function transfer(User $user, Ticket $ticket): bool
    {
        // Super admin and branch admin can transfer tickets
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('branch_admin')) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can accept the ticket.
     */
    public function accept(User $user, Ticket $ticket): bool
    {
        // Only assigned engineer can accept tickets
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $ticket->assigned_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can reject the ticket.
     */
    public function reject(User $user, Ticket $ticket): bool
    {
        // Only assigned engineer can reject tickets
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $ticket->assigned_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can start a visit for the ticket.
     */
    public function startVisit(User $user, Ticket $ticket): bool
    {
        // Only assigned engineer can start visits
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $ticket->assigned_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can submit a report for the visit.
     */
    public function submitReport(User $user, \App\Models\TicketVisit $visit): bool
    {
        // Only assigned engineer can submit reports
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can add signatures to the visit.
     */
    public function addSignature(User $user, \App\Models\TicketVisit $visit): bool
    {
        // Only assigned engineer can add signatures
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can finish the visit.
     */
    public function finishVisit(User $user, \App\Models\TicketVisit $visit): bool
    {
        // Only assigned engineer can finish visits
        if ($user->hasRole('engineer')) {
            $engineer = $user->employee?->employable;
            if (!$engineer) return false;
            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }
}