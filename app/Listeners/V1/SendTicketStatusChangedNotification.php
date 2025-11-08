<?php

namespace App\Listeners\V1;

use App\Enum\SalesOrderStatusEnum;
use App\Events\TicketStatusChanged;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendTicketStatusChangedNotification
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
    public function handle(TicketStatusChanged $event): void
    {
        $ticket = $event->ticket;
        $oldStatus = $event->oldStatus;
        $newStatus = $event->newStatus;

        // Notify dashboard users about status change
        $dashboardUsers = $this->resolver->getTicketRecipients($ticket);
        foreach ($dashboardUsers as $user) {
            $user->notify(new TicketEventNotification($ticket, 'status_changed', [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
            ]));
        }

        // Handle specific status changes for mobile app users
        if ($newStatus === 'need_signature' && $ticket->customer) {
            // Notify customer to sign
            $ticket->customer->notify(new TicketEventNotification($ticket, 'need_signature'));
        }
    }
}

