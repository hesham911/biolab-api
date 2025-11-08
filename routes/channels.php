<?php

use App\Models\Ticket;
use App\Policies\TicketPolicy;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('ticket.{ticketId}', function ($user, int $ticketId) {
    $ticket = Ticket::find($ticketId);
    
    if (!$ticket) {
        return false;
    }

    // Use TicketPolicy to check if user can view the ticket
    $policy = new TicketPolicy();
    return $policy->view($user, $ticket);
});

// Public channel - no authorization needed
// Note: Channel name uses dot (.) not dash (-)
Broadcast::channel('user.{id}', function ($user, int $id) {
    return true; // Public channel, anyone can listen
});

