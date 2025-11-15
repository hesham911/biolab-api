<?php

namespace App\Listeners\V1;

use App\Events\Api\TicketRequested;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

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

        try {
            // Resolve recipients
            $dashboardUsers = $this->resolver->getTicketRecipients($ticket);

            Log::info('SendTicketCreatedNotification: resolved recipients', [
                'ticket_id' => $ticket->id ?? null,
                'recipients_count' => $dashboardUsers->count(),
                'recipient_ids' => $dashboardUsers->pluck('id')->all(),
            ]);

            // Notify dashboard users
            foreach ($dashboardUsers as $user) {
                try {
                    // Prevent duplicate "created" notifications for the same ticket & user
                    $alreadyExists = $user->notifications()
                        ->where('type', TicketEventNotification::class)
                        ->where('data->type', 'ticket')
                        ->where('data->entity', 'ticket')
                        ->where('data->entity_id', $ticket->id)
                        ->where('data->event_type', 'created')
                        ->exists();

                    if ($alreadyExists) {
                        Log::info('SendTicketCreatedNotification: skipping duplicate notification for user', [
                            'ticket_id' => $ticket->id ?? null,
                            'user_id' => $user->id ?? null,
                        ]);
                        continue;
                    }

                    $user->notify(new TicketEventNotification($ticket, 'created'));
                } catch (\Throwable $e) {
                    Log::error('SendTicketCreatedNotification: failed to notify user', [
                        'ticket_id' => $ticket->id ?? null,
                        'user_id' => $user->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('SendTicketCreatedNotification: handle failed', [
                'ticket_id' => $ticket->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

