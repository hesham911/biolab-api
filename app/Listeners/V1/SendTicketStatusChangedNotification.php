<?php

namespace App\Listeners\V1;

use App\Events\TicketStatusChanged;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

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

        try {
            // Notify dashboard users about status change
            $dashboardUsers = $this->resolver->getTicketRecipients($ticket);

            Log::info('SendTicketStatusChangedNotification: resolved dashboard recipients', [
                'ticket_id' => $ticket->id ?? null,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'recipients_count' => $dashboardUsers->count(),
                'recipient_ids' => $dashboardUsers->pluck('id')->all(),
            ]);

            foreach ($dashboardUsers as $user) {
                try {
                    $notification = new TicketEventNotification($ticket, 'status_changed', [
                        'old_status' => $oldStatus,
                        'new_status' => $newStatus,
                    ]);

                    // Prevent duplicate status_changed notifications for the same ticket, same transition (old_status -> new_status) & user
                    // Check for exact same transition regardless of time to prevent duplicates from multiple event fires
                    $duplicateExists = $user->notifications()
                        ->where('type', TicketEventNotification::class)
                        ->where('data->type', 'ticket')
                        ->where('data->entity', 'ticket')
                        ->where('data->entity_id', $ticket->id)
                        ->where('data->event_type', 'status_changed')
                        ->where('data->old_status', $oldStatus)
                        ->where('data->new_status', $newStatus)
                        ->exists();

                    if ($duplicateExists) {
                        Log::info('SendTicketStatusChangedNotification: skipping duplicate DB notification for user, broadcasting only', [
                            'ticket_id' => $ticket->id ?? null,
                            'user_id' => $user->id ?? null,
                            'old_status' => $oldStatus,
                            'new_status' => $newStatus,
                        ]);

                        // Trigger realtime broadcast (Pusher) without creating a new DB row
                        $notification->toArray($user);

                        continue;
                    }

                    // Normal path: create DB notification + broadcast realtime
                    $user->notify($notification);
                } catch (\Throwable $e) {
                    Log::error('SendTicketStatusChangedNotification: failed to notify user', [
                        'ticket_id' => $ticket->id ?? null,
                        'user_id' => $user->id ?? null,
                        'old_status' => $oldStatus,
                        'new_status' => $newStatus,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Handle specific status changes for mobile app users
            if ($newStatus === 'need_signature' && $ticket->customer) {
                try {
                    // Prevent duplicate need_signature notifications for the same ticket & customer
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
                } catch (\Throwable $e) {
                    Log::error('SendTicketStatusChangedNotification: failed to notify customer for need_signature', [
                        'ticket_id' => $ticket->id ?? null,
                        'customer_id' => $ticket->customer->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('SendTicketStatusChangedNotification: handle failed', [
                'ticket_id' => $ticket->id ?? null,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
