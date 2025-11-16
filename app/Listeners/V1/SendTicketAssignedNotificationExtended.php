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
            // Notify the assigned engineer (mobile app)
            if ($ticket->assignedEngineer) {
                try {
                    // Prevent duplicate "assigned" notifications for the same ticket & engineer
                    $duplicateExists = $ticket->assignedEngineer->notifications()
                        ->where('type', TicketEventNotification::class)
                        ->where('data->type', 'ticket')
                        ->where('data->entity', 'ticket')
                        ->where('data->entity_id', $ticket->id)
                        ->where('data->event_type', 'assigned')
                        // Only consider very recent notifications (avoid double-click / retry duplicates)
                        ->where('created_at', '>=', now()->subSeconds(10))
                        ->exists();

                    if ($duplicateExists) {
                        Log::info('SendTicketAssignedNotificationExtended: skipping duplicate engineer notification', [
                            'ticket_id' => $ticket->id ?? null,
                            'engineer_id' => $ticket->assigned_engineer_id ?? null,
                        ]);
                        // Skip sending a duplicate notification
                        return;
                    }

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
        } catch (\Throwable $e) {
            Log::error('SendTicketAssignedNotificationExtended: handle failed', [
                'ticket_id' => $ticket->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

