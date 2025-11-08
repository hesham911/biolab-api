<?php

namespace App\Providers;

use App\Events\Api\TicketRequested;
use App\Events\SalesOrderCreated;
use App\Events\SalesOrderStatusChanged;
use App\Events\TicketAssigned;
use App\Events\TicketStatusChanged;
use App\Listeners\SendTicketAssignedNotification;
use App\Listeners\V1\SendSalesOrderCreatedNotification;
use App\Listeners\V1\SendSalesOrderStatusChangedNotification;
use App\Listeners\V1\SendTicketAssignedNotificationExtended;
use App\Listeners\V1\SendTicketCreatedNotification;
use App\Listeners\V1\SendTicketStatusChangedNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        // Ticket Events
        TicketRequested::class => [
            SendTicketCreatedNotification::class,
        ],
        TicketAssigned::class => [
            SendTicketAssignedNotification::class, // Original listener
            SendTicketAssignedNotificationExtended::class, // Extended with FCM/WhatsApp
        ],
        TicketStatusChanged::class => [
            SendTicketStatusChangedNotification::class,
        ],

        // Sales Order Events
        SalesOrderCreated::class => [
            SendSalesOrderCreatedNotification::class,
        ],
        SalesOrderStatusChanged::class => [
            SendSalesOrderStatusChangedNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}

