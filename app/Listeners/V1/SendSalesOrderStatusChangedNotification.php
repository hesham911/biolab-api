<?php

namespace App\Listeners\V1;

use App\Events\SalesOrderStatusChanged;
use App\Notifications\V1\Sales\SalesOrderEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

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

        // Notify dashboard users
        $dashboardUsers = $this->resolver->getSalesOrderRecipients($salesOrder);
        foreach ($dashboardUsers as $user) {
            $user->notify(new SalesOrderEventNotification($salesOrder, 'status_changed', [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
            ]));
        }

        // Handle specific status notifications
        switch ($newStatus) {
            case 'to_store':
                // Notify stocker
                if ($salesOrder->stocker) {
                    $salesOrder->stocker->notify(new SalesOrderEventNotification($salesOrder, 'assigned_to_stocker'));
                }
                break;

            case 'to_delivery':
                // Notify delivery person
                if ($salesOrder->delivery) {
                    $salesOrder->delivery->notify(new SalesOrderEventNotification($salesOrder, 'assigned_to_delivery'));
                }
                break;

            case 'out_for_delivery':
                // Notify customer
                if ($salesOrder->customer) {
                    $salesOrder->customer->notify(new SalesOrderEventNotification($salesOrder, 'out_for_delivery'));
                }
                break;

            case 'delivered':
                // Notify customer, seller, exhibition, stocker
                if ($salesOrder->customer) {
                    $salesOrder->customer->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                }
                if ($salesOrder->seller) {
                    $salesOrder->seller->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                }
                if ($salesOrder->exhibition) {
                    $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                }
                if ($salesOrder->stocker) {
                    $salesOrder->stocker->notify(new SalesOrderEventNotification($salesOrder, 'delivered'));
                }
                break;

            case 'on_hold':
                // Notify seller and exhibition
                if ($salesOrder->seller) {
                    $salesOrder->seller->notify(new SalesOrderEventNotification($salesOrder, 'on_hold'));
                }
                if ($salesOrder->exhibition) {
                    $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'on_hold'));
                }
                break;

            case 'cancelled':
                // Notify seller and exhibition
                if ($salesOrder->seller) {
                    $salesOrder->seller->notify(new SalesOrderEventNotification($salesOrder, 'cancelled'));
                }
                if ($salesOrder->exhibition) {
                    $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'cancelled'));
                }
                break;
        }
    }
}

