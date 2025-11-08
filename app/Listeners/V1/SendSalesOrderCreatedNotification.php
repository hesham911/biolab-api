<?php

namespace App\Listeners\V1;

use App\Events\SalesOrderCreated;
use App\Notifications\V1\Sales\SalesOrderEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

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

        // Notify dashboard users
        $dashboardUsers = $this->resolver->getSalesOrderRecipients($salesOrder);
        foreach ($dashboardUsers as $user) {
            $user->notify(new SalesOrderEventNotification($salesOrder, 'created'));
        }

        // If created by seller, notify exhibition
        if ($salesOrder->source === 'seller' && $salesOrder->exhibition) {
            $salesOrder->exhibition->notify(new SalesOrderEventNotification($salesOrder, 'assigned_to_exhibition'));
        }
    }
}

