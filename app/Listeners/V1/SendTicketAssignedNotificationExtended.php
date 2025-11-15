<?php

namespace App\Listeners\V1;

use App\Events\TicketAssigned;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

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

        try {
            // Notify the assigned engineer
            if ($ticket->assignedEngineer) {
                try {
                    $ticket->assignedEngineer->notify(new TicketEventNotification($ticket, 'assigned'));
                    Log::info('SendTicketAssignedNotificationExtended: notified engineer', [
                        'ticket_id' => $ticket->id ?? null,
                        'engineer_id' => $ticket->assigned_engineer_id ?? null,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('SendTicketAssignedNotificationExtended: failed to notify engineer', [
                        'ticket_id' => $ticket->id ?? null,
                        'engineer_id' => $ticket->assigned_engineer_id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Notify dashboard users
            $dashboardUsers = $this->resolver->getTicketRecipients($ticket);
            Log::info('SendTicketAssignedNotificationExtended: resolved dashboard recipients', [
                'ticket_id' => $ticket->id ?? null,
                'recipients_count' => $dashboardUsers->count(),
                'recipient_ids' => $dashboardUsers->pluck('id')->all(),
            ]);

            foreach ($dashboardUsers as $user) {
                try {
                    $user->notify(new TicketEventNotification($ticket, 'status_changed', [
                        'new_status' => 'assigned',
                    ]));
                } catch (\Throwable $e) {
                    Log::error('SendTicketAssignedNotificationExtended: failed to notify user', [
                        'ticket_id' => $ticket->id ?? null,
                        'user_id' => $user->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('SendTicketAssignedNotificationExtended: handle failed', [
                'ticket_id' => $ticket->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

