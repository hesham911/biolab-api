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
            // Admin users can delete if they are super admin OR if they are the message owner
            if ($user->hasRole(['super-admin', 'super_admin'])) {
                return true;
            }
            
            // Check if admin is the message owner
            return $message->sender_type === 'App\Models\User' && $message->sender_id === $user->id;
        }

        // For employees, check if they are the message owner
        if ($user instanceof \App\Models\Employee) {
            return $message->sender_type === 'App\Models\Employee' && $message->sender_id === $user->id;
        }

        return false;
    }
}

