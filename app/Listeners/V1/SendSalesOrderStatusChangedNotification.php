<?php

namespace App\Listeners\V1;

use App\Events\SalesOrderStatusChanged;
use App\Notifications\V1\Sales\SalesOrderEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

class SendSalesOrderStatusChangedNotification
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
    public function handle(SalesOrderStatusChanged $event): void
    {
        $salesOrder = $event->salesOrder;
        $oldStatus = $event->oldStatus;
        $newStatus = $event->newStatus;

        try {
            // Notify dashboard users
            $dashboardUsers = $this->resolver->getSalesOrderRecipients($salesOrder);

            Log::info('SendSalesOrderStatusChangedNotification: resolved dashboard recipients', [
                'sales_order_id' => $salesOrder->id ?? null,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'recipients_count' => $dashboardUsers->count(),
                'recipient_ids' => $dashboardUsers->pluck('id')->all(),
            ]);

            foreach ($dashboardUsers as $user) {
                try {
                    $notification = new SalesOrderEventNotification($salesOrder, 'status_changed', [
                        'old_status' => $oldStatus,
                        'new_status' => $newStatus,
                    ]);

                    // Prevent duplicate status_changed notifications for the same order, same new_status & user
                    $duplicateExists = $user->notifications()
                        ->where('type', SalesOrderEventNotification::class)
                        ->where('data->type', 'sales')
                        ->where('data->entity', 'sales_order')
                        ->where('data->entity_id', $salesOrder->id)
                        ->where('data->event_type', 'status_changed')
                        ->where('data->new_status', $newStatus)
                        ->where('created_at', '>=', now()->subSeconds(5))
                        ->exists();

                    if ($duplicateExists) {
                        Log::info('SendSalesOrderStatusChangedNotification: skipping duplicate DB notification for dashboard user, broadcasting only', [
                            'sales_order_id' => $salesOrder->id ?? null,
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
                    Log::error('SendSalesOrderStatusChangedNotification: failed to notify dashboard user', [
                        'sales_order_id' => $salesOrder->id ?? null,
                        'user_id' => $user->id ?? null,
                        'old_status' => $oldStatus,
                        'new_status' => $newStatus,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Handle specific status notifications
            switch ($newStatus) {
                case 'to_store':
                    // Notify stocker
                    if ($salesOrder->stocker) {
                        try {
                            $salesOrder->stocker->notify(new SalesOrderEventNotification($salesOrder, 'assigned_to_stocker'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify stocker', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'stocker_id' => $salesOrder->stocker_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;

                case 'to_delivery':
                    // Notify delivery person
                    if ($salesOrder->delivery) {
                        try {
                            $salesOrder->delivery->notify(new SalesOrderEventNotification($salesOrder, 'assigned_to_delivery'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify delivery', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'delivery_id' => $salesOrder->delivery_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;

                case 'out_for_delivery':
                    // Notify customer
                    if ($salesOrder->customer) {
                        try {
                            $salesOrder->customer->notify(new SalesOrderEventNotification($salesOrder, 'out_for_delivery'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify customer (out_for_delivery)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'customer_id' => $salesOrder->customer_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;

                case 'delivered':
                    // Notify customer, seller, exhibition, stocker
                    if ($salesOrder->customer) {
                        try {
                            $salesOrder->customer->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify customer (delivered)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'customer_id' => $salesOrder->customer_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    if ($salesOrder->seller) {
                        try {
                            $salesOrder->seller->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify seller (delivered)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'seller_id' => $salesOrder->seller_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    if ($salesOrder->exhibition) {
                        try {
                            $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify exhibition (delivered)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'exhibition_id' => $salesOrder->exhibition_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    if ($salesOrder->stocker) {
                        try {
                            $salesOrder->stocker->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify stocker (delivered)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'stocker_id' => $salesOrder->stocker_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;

                case 'delivery_failed':
                    // Notify the stocker: reassignment / retry is driven from
                    // the stock side. The customer is deliberately not told a
                    // delivery attempt failed.
                    if ($salesOrder->stocker) {
                        try {
                            $salesOrder->stocker->notify(new SalesOrderEventNotification($salesOrder, 'delivery_failed'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify stocker (delivery_failed)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'stocker_id' => $salesOrder->stocker_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;

                case 'on_hold':
                    // Notify seller and exhibition
                    if ($salesOrder->seller) {
                        try {
                            $salesOrder->seller->notify(new SalesOrderEventNotification($salesOrder, 'on_hold'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify seller (on_hold)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'seller_id' => $salesOrder->seller_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    if ($salesOrder->exhibition) {
                        try {
                            $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'on_hold'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify exhibition (on_hold)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'exhibition_id' => $salesOrder->exhibition_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;

                case 'cancelled':
                    // Notify seller and exhibition
                    if ($salesOrder->seller) {
                        try {
                            $salesOrder->seller->notify(new SalesOrderEventNotification($salesOrder, 'cancelled'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify seller (cancelled)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'seller_id' => $salesOrder->seller_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    if ($salesOrder->exhibition) {
                        try {
                            $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'cancelled'));
                        } catch (\Throwable $e) {
                            Log::error('SendSalesOrderStatusChangedNotification: failed to notify exhibition (cancelled)', [
                                'sales_order_id' => $salesOrder->id ?? null,
                                'exhibition_id' => $salesOrder->exhibition_id ?? null,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    break;
            }
        } catch (\Throwable $e) {
            Log::error('SendSalesOrderStatusChangedNotification: handle failed', [
                'sales_order_id' => $salesOrder->id ?? null,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
