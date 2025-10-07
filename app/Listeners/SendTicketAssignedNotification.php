<?php

namespace App\Listeners;

use App\Events\TicketAssigned;
use App\Notifications\V1\TicketAssignedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendTicketAssignedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(TicketAssigned $event): void
    {
        $ticket = $event->ticket;
        $engineer = $ticket->assignedEngineer;

        if ($engineer && $engineer->employee && $engineer->employee->user) {
            $engineer->employee->user->notify(new TicketAssignedNotification($ticket));
        }
    }
}