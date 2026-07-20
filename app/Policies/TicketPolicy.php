<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    /**
     * Check if the authenticated user is a User model (admin)
     */
    private function isUser($user): bool
    {
        return $user instanceof \App\Models\User;
    }

    /**
     * Check if the authenticated user is an Employee model (customer/engineer/etc)
     */
    private function isEmployee($user): bool
    {
        return $user instanceof \App\Models\Employee;
    }

    /**
     * Determine whether the user can view any tickets.
     */
    public function viewAny($user): bool
    {
        // User (admin) can view all tickets
        if ($this->isUser($user)) {
            return true;
        }

        // Employee (customer/engineer) can view tickets
        if ($this->isEmployee($user)) {
            return $user->isCustomer() || $user->isEngineer();
        }

        return false;
    }

    /**
     * Determine whether the user can view the ticket.
     */
    public function view($user, Ticket $ticket): bool
    {
        // User (admin) can view all tickets or tickets for their branches
        if ($this->isUser($user)) {
            // If user has no branches, they can view all tickets (super admin)
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true;
            }

            // Otherwise, check if ticket belongs to user's branches
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        // Employee (engineer) can view assigned tickets
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            if (! $engineer) {
                return false;
            }

            return $ticket->assigned_engineer_id === $engineer->id;
        }

        // Employee (customer) can view their own tickets
        if ($this->isEmployee($user) && $user->isCustomer()) {
            $customer = $user->employable;
            if (! $customer) {
                return false;
            }

            return $ticket->customer_id === $customer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can submit signatures through the engineer
     * application for this ticket.
     *
     * Only the engineer currently assigned to the ticket may do so. This covers
     * the engineer's own signature, the customer signature captured on the
     * engineer's device, and the combined submission of both.
     */
    public function submitSignatureAsEngineer($user, Ticket $ticket): bool
    {
        if (! $this->isEmployee($user) || ! $user->isEngineer()) {
            return false;
        }

        $engineer = $user->employable;
        if (! $engineer) {
            return false;
        }

        return $ticket->assigned_engineer_id === $engineer->id;
    }

    /**
     * Determine whether the user can submit a customer signature through the
     * customer application for this ticket.
     *
     * Only the customer the ticket belongs to may do so, which keeps signing
     * scoped to the owning customer/organization.
     */
    public function submitSignatureAsCustomer($user, Ticket $ticket): bool
    {
        if (! $this->isEmployee($user) || ! $user->isCustomer()) {
            return false;
        }

        $customer = $user->employable;
        if (! $customer) {
            return false;
        }

        return $ticket->customer_id === $customer->id;
    }

    /**
     * Determine whether the user can create tickets.
     */
    public function create($user): bool
    {
        // Customer can create client_request tickets
        // Engineer can create periodic tickets
        return $this->isEmployee($user) && ($user->isCustomer() || $user->isEngineer());
    }

    /**
     * Determine whether the user can update the ticket.
     */
    public function update($user, Ticket $ticket): bool
    {
        // Only User (admin) can update tickets
        if ($this->isUser($user)) {
            // If user has no branches, they can update all tickets (super admin)
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true;
            }

            // Otherwise, check if ticket belongs to user's branches
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can delete the ticket.
     */
    public function delete($user, Ticket $ticket): bool
    {
        // Only User (admin) can delete tickets
        if ($this->isUser($user)) {
            // If user has no branches, they can delete all tickets (super admin)
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true;
            }

            // Otherwise, check if ticket belongs to user's branches
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can assign the ticket.
     */
    public function assign($user, Ticket $ticket): bool
    {
        // Only User (admin) can assign tickets
        if ($this->isUser($user)) {
            // If user has no branches, they can assign all tickets (super admin)
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true;
            }

            // If ticket is not assigned yet, check if customer belongs to user's branches
            if (! $ticket->assigned_branch_id) {
                $customerBranchIds = $ticket->customer->branches()->pluck('branch_id');

                return $userBranchIds->intersect($customerBranchIds)->isNotEmpty();
            }

            // Otherwise, check if ticket belongs to user's branches
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can transfer the ticket.
     */
    public function transfer($user, Ticket $ticket): bool
    {
        // Only User (admin) can transfer tickets
        if ($this->isUser($user)) {
            // If user has no branches, they can transfer all tickets (super admin)
            $userBranchIds = $user->branches()->pluck('branch_id');
            if ($userBranchIds->isEmpty()) {
                return true;
            }

            // Otherwise, check if ticket belongs to user's branches
            return $userBranchIds->contains($ticket->assigned_branch_id);
        }

        return false;
    }

    /**
     * Determine whether the user can accept the ticket.
     */
    public function accept($user, Ticket $ticket): bool
    {
        // Only Employee (engineer) can accept tickets
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            if (! $engineer) {
                return false;
            }

            return $ticket->assigned_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can reject the ticket.
     */
    public function reject($user, Ticket $ticket): bool
    {
        // Only Employee (engineer) can reject tickets
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            if (! $engineer) {
                return false;
            }

            return $ticket->assigned_engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can submit a report for the visit.
     */
    public function submitReport($user, \App\Models\TicketVisit $visit): bool
    {
        // Only Employee (engineer) can submit reports
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            if (! $engineer) {
                return false;
            }

            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can add signatures to the visit.
     */
    public function addSignature($user, \App\Models\TicketVisit $visit): bool
    {
        // Employee (engineer) can add signatures for their visits
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            if (! $engineer) {
                return false;
            }

            return $visit->engineer_id === $engineer->id;
        }

        // Employee (customer) can add signatures for their tickets
        if ($this->isEmployee($user) && $user->isCustomer()) {
            $customer = $user->employable;
            if (! $customer) {
                return false;
            }

            return $visit->ticket->customer_id === $customer->id;
        }

        return false;
    }

    /**
     * Determine whether the user can finish the visit.
     */
    public function finishVisit($user, \App\Models\TicketVisit $visit): bool
    {
        // Only Employee (engineer) can finish visits
        if ($this->isEmployee($user) && $user->isEngineer()) {
            $engineer = $user->employable;
            if (! $engineer) {
                return false;
            }

            return $visit->engineer_id === $engineer->id;
        }

        return false;
    }
}
