<?php

namespace App\Listeners\V1;

use App\Events\SalesOrderCreated;
use App\Notifications\V1\Sales\SalesOrderEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

class SendSalesOrderCreatedNotification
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
    public function handle(SalesOrderCreated $event): void
    {
        $salesOrder = $event->salesOrder;

        try {
            // Notify dashboard users
            $dashboardUsers = $this->resolver->getSalesOrderRecipients($salesOrder);

            Log::info('SendSalesOrderCreatedNotification: resolved dashboard recipients', [
                'sales_order_id' => $salesOrder->id ?? null,
                'recipients_count' => $dashboardUsers->count(),
                'recipient_ids' => $dashboardUsers->pluck('id')->all(),
            ]);

            foreach ($dashboardUsers as $user) {
                try {
                    $notification = new SalesOrderEventNotification($salesOrder, 'created');

                    // Prevent duplicate "created" notifications for the same order & user
                    $alreadyExists = $user->notifications()
                        ->where('type', SalesOrderEventNotification::class)
                        ->where('data->type', 'sales')
                        ->where('data->entity', 'sales_order')
                        ->where('data->entity_id', $salesOrder->id)
                        ->where('data->event_type', 'created')
                        ->exists();

                    if ($alreadyExists) {
                        Log::info('SendSalesOrderCreatedNotification: skipping duplicate DB notification for user, broadcasting only', [
                            'sales_order_id' => $salesOrder->id ?? null,
                            'user_id' => $user->id ?? null,
                        ]);

                        // Trigger realtime broadcast (Pusher) without creating a new DB row
                        $notification->toArray($user);
                        continue;
                    }

                    // Normal path: create DB notification + broadcast realtime
                    $user->notify($notification);
                } catch (\Throwable $e) {
                    Log::error('SendSalesOrderCreatedNotification: failed to notify user', [
                        'sales_order_id' => $salesOrder->id ?? null,
                        'user_id' => $user->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // If created by seller, notify exhibition
            if ($salesOrder->source === 'seller' && $salesOrder->exhibition) {
                try {
                    $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'assigned_to_exhibition'));
                    Log::info('SendSalesOrderCreatedNotification: notified exhibition', [
                        'sales_order_id' => $salesOrder->id ?? null,
                        'exhibition_id' => $salesOrder->exhibition_id ?? null,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('SendSalesOrderCreatedNotification: failed to notify exhibition', [
                        'sales_order_id' => $salesOrder->id ?? null,
                        'exhibition_id' => $salesOrder->exhibition_id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('SendSalesOrderCreatedNotification: handle failed', [
                'sales_order_id' => $salesOrder->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

