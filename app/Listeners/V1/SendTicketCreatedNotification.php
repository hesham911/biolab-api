<?php

namespace App\Listeners\V1;

use App\Events\Api\TicketRequested;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendTicketCreatedNotification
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
    public function handle(TicketRequested $event): void
    {
        $ticket = $event->ticket;

        // Notify dashboard users
        $dashboardUsers = $this->resolver->getTicketRecipients($ticket);
        foreach ($dashboardUsers as $user) {
            $user->notify(new TicketEventNotification($ticket, 'created'));
        }
    }
}

