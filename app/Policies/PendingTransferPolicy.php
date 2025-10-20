<?php

namespace App\Policies;

use App\Models\PendingTransfer;
use App\Models\Ticket;
use App\Models\User;

class PendingTransferPolicy
{
    /**
     * Determine if the user is a User model (admin)
     */
    private function isUser($user): bool
    {
        return $user instanceof \App\Models\User;
    }

    /**
     * Determine if the user is an Employee model (engineer/customer)
     */
    private function isEmployee($user): bool
    {
        return $user instanceof \App\Models\Employee;
    }

    /**
     * Determine if the user can view transfer requests
     */
    public function viewAny($user): bool
    {
        // Admins can view all
        if ($this->isUser($user)) {
            return true;
        }

        // Engineers can view their own transfer requests
        return $this->isEmployee($user) && $user->isEngineer();
    }

    /**
     * Determine if the user can view a specific transfer request
     */
    public function view($user, PendingTransfer $transfer): bool
    {
        // Admin can view all
        if ($this->isUser($user)) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true; // Super admin
            }
            
            // Branch admin can view transfers in their branches
            return $userBranchIds->contains($transfer->ticket->assigned_branch_id);
        }

        // Engineer can view if they're the from or to engineer
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            return $transfer->from_engineer_id === $engineer->id 
                || $transfer->to_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine if the user can create a transfer request for a ticket
     */
    public function create($user, Ticket $ticket): bool
    {
        // Only engineers assigned to the ticket can request transfer
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            return $ticket->assigned_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine if the user can approve/reject a transfer request
     */
    public function review($user, PendingTransfer $transfer): bool
    {
        // Only admins can review transfer requests
        if ($this->isUser($user)) {
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true; // Super admin
            }
            
            // Branch admin can review transfers in their branches
            return $userBranchIds->contains($transfer->ticket->assigned_branch_id);
        }

        return false;
    }
}

