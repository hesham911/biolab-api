<?php

namespace App\Listeners\V1;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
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
            if ($ticket->status === TicketStatusEnum::NEED_SIGNATURE && $ticket->type === TicketTypeEnum::PERIODIC) {
                $duplicateExists = $ticket->customer->notifications()
                    ->where('type', TicketEventNotification::class)
                    ->where('data->type', 'ticket')
                    ->where('data->entity', 'ticket')
                    ->where('data->entity_id', $ticket->id)
                    ->where('data->event_type', 'need_signature')
                    ->exists();

                if ($duplicateExists) {
                    Log::info('SendTicketStatusChangedNotification: skipping duplicate customer notification for need_signature', [
                        'ticket_id' => $ticket->id ?? null,
                        'customer_id' => $ticket->customer->id ?? null,
                    ]);
                } else {
                    $ticket->customer->notify(new TicketEventNotification($ticket, 'need_signature'));
                    Log::info('SendTicketStatusChangedNotification: notified customer for need_signature', [
                        'ticket_id' => $ticket->id ?? null,
                        'customer_id' => $ticket->customer->id ?? null,
                    ]);
                }
            }
            // Notify dashboard users
            foreach ($dashboardUsers as $user) {
                try {
                    $notification = new TicketEventNotification($ticket, 'created');

                    // Prevent duplicate "created" notifications for the same ticket & user
                    $alreadyExists = $user->notifications()
                        ->where('type', TicketEventNotification::class)
                        ->where('data->type', 'ticket')
                        ->where('data->entity', 'ticket')
                        ->where('data->entity_id', $ticket->id)
                        ->where('data->event_type', 'created')
                        ->exists();

                    if ($alreadyExists) {
                        Log::info('SendTicketCreatedNotification: skipping duplicate DB notification for user, broadcasting only', [
                            'ticket_id' => $ticket->id ?? null,
                            'user_id' => $user->id ?? null,
                        ]);

                        // Trigger realtime broadcast (Pusher) without creating a new DB row
                        $notification->toArray($user);

                        continue;
                    }

                    // Normal path: create DB notification + broadcast realtime
                    $user->notify($notification);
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
