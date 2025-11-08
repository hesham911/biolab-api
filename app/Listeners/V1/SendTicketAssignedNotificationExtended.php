<?php

namespace App\Listeners\V1;

use App\Events\TicketAssigned;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendTicketAssignedNotificationExtended
{
    // use InteractsWithQueue; // معطل للإرسال المباشر

    protected NotificationRecipientResolver $resolver;

    public function __construct(NotificationRecipientResolver $resolver)
    {
        $this->resolver = $resolver;
    }

    /**
     * Handle the event.
     */
    public function handle(TicketAssigned $event): void
    {
        $ticket = $event->ticket;

        // Notify the assigned engineer
        if ($ticket->assignedEngineer) {
            $ticket->assignedEngineer->notify(new TicketEventNotification($ticket, 'assigned'));
        }

        // Notify dashboard users
        $dashboardUsers = $this->resolver->getTicketRecipients($ticket);
        foreach ($dashboardUsers as $user) {
            $user->notify(new TicketEventNotification($ticket, 'status_changed', [
                'new_status' => 'assigned',
            ]));
        }
    }
}

