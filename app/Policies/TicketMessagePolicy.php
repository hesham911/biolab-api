<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;

class TicketMessagePolicy
{
    /**
     * Determine if the user can view messages for a ticket
     */
    public function view($user, Ticket $ticket): bool
    {
        // Delegate to TicketPolicy - if user can view ticket, they can view messages
        return (new TicketPolicy())->view($user, $ticket);
    }

    /**
     * Determine if the user can create a message for a ticket
     */
    public function create($user, Ticket $ticket): bool
    {
        // Delegate to TicketPolicy - if user can view ticket, they can post messages
        return (new TicketPolicy())->view($user, $ticket);
    }

    /**
     * Determine if the user can delete a message
     */
    public function delete($user, TicketMessage $message): bool
    {
        // Only super admin or message owner can delete
        if ($user instanceof \App\Models\User) {
            // Admin users
            return $user->hasRole(['super-admin', 'super_admin']);
        }

        // Message owner
        return $message->user_id === $user->id;
    }
}

