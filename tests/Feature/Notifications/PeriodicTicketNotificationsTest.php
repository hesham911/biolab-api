<?php

namespace Tests\Feature\Notifications;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Events\Api\TicketRequested;
use App\Listeners\V1\SendTicketCreatedNotification;
use App\Models\Customer;
use App\Models\Ticket;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Services\V1\Notifications\NotificationRecipientResolver;
use Illuminate\Support\Collection;
use Mockery;
use Tests\TestCase;

class PeriodicTicketNotificationsTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_send_ticket_created_notification_sends_need_signature_to_customer_for_periodic_ticket(): void
    {
        // Create mock customer with notification capability
        $customer = Mockery::mock(Customer::class)->makePartial();
        $customer->id = 1;

        // Track if notify was called with the right parameters
        $notificationSent = false;
        $notificationEventType = null;

        $customer->shouldReceive('notifications')->andReturn(
            Mockery::mock()->shouldReceive('where')->andReturnSelf()
                ->shouldReceive('exists')->andReturn(false)
                ->getMock()
        );

        $customer->shouldReceive('notify')
            ->once()
            ->with(Mockery::on(function ($notification) use (&$notificationSent, &$notificationEventType) {
                if ($notification instanceof TicketEventNotification) {
                    $notificationSent = true;
                    $notificationEventType = $notification->eventType;

                    return true;
                }

                return false;
            }));

        // Create mock ticket with periodic type and need_signature status (using Enums)
        $ticket = Mockery::mock(Ticket::class)->makePartial();
        $ticket->id = 1;
        $ticket->status = TicketStatusEnum::NEED_SIGNATURE;
        $ticket->type = TicketTypeEnum::PERIODIC;
        $ticket->customer = $customer;

        // Mock the resolver to return empty dashboard users
        $resolver = Mockery::mock(NotificationRecipientResolver::class);
        $resolver->shouldReceive('getTicketRecipients')
            ->with($ticket)
            ->andReturn(new Collection);

        // Create the listener
        $listener = new SendTicketCreatedNotification($resolver);

        // Create the event
        $event = new TicketRequested($ticket, $customer);

        // Handle the event
        $listener->handle($event);

        // Assert notification was sent with correct event type
        $this->assertTrue($notificationSent, 'Notification should be sent to customer');
        $this->assertEquals('need_signature', $notificationEventType, 'Notification event type should be need_signature');
    }

    public function test_send_ticket_created_notification_does_not_send_need_signature_for_non_periodic_ticket(): void
    {
        // Track if notify was called
        $notifyCalled = false;

        // Create mock customer
        $customer = Mockery::mock(Customer::class)->makePartial();
        $customer->id = 1;
        $customer->shouldReceive('notify')->andReturnUsing(function () use (&$notifyCalled) {
            $notifyCalled = true;
        });

        // Create mock ticket with non-periodic type
        $ticket = Mockery::mock(Ticket::class)->makePartial();
        $ticket->id = 1;
        $ticket->status = TicketStatusEnum::REQUESTED;
        $ticket->type = TicketTypeEnum::CLIENT_REQUEST;
        $ticket->customer = $customer;

        // Mock the resolver to return empty dashboard users
        $resolver = Mockery::mock(NotificationRecipientResolver::class);
        $resolver->shouldReceive('getTicketRecipients')
            ->with($ticket)
            ->andReturn(new Collection);

        // Create the listener
        $listener = new SendTicketCreatedNotification($resolver);

        // Create the event
        $event = new TicketRequested($ticket, $customer);

        // Handle the event
        $listener->handle($event);

        // Assert notify was NOT called
        $this->assertFalse($notifyCalled, 'Customer should NOT receive notification for non-periodic ticket');
    }

    public function test_duplicate_need_signature_notifications_are_prevented(): void
    {
        // Track if notify was called
        $notifyCalled = false;

        // Create mock customer that already has a notification
        $customer = Mockery::mock(Customer::class)->makePartial();
        $customer->id = 1;
        $customer->shouldReceive('notifications')->andReturn(
            Mockery::mock()->shouldReceive('where')->andReturnSelf()
                ->shouldReceive('exists')->andReturn(true) // Duplicate exists
                ->getMock()
        );
        $customer->shouldReceive('notify')->andReturnUsing(function () use (&$notifyCalled) {
            $notifyCalled = true;
        });

        // Create mock ticket with periodic type and need_signature status
        $ticket = Mockery::mock(Ticket::class)->makePartial();
        $ticket->id = 1;
        $ticket->status = TicketStatusEnum::NEED_SIGNATURE;
        $ticket->type = TicketTypeEnum::PERIODIC;
        $ticket->customer = $customer;

        // Mock the resolver to return empty dashboard users
        $resolver = Mockery::mock(NotificationRecipientResolver::class);
        $resolver->shouldReceive('getTicketRecipients')
            ->with($ticket)
            ->andReturn(new Collection);

        // Create the listener
        $listener = new SendTicketCreatedNotification($resolver);

        // Create the event
        $event = new TicketRequested($ticket, $customer);

        // Handle the event
        $listener->handle($event);

        // Assert notify was NOT called because duplicate exists
        $this->assertFalse($notifyCalled, 'Customer should NOT receive duplicate notification');
    }

    public function test_periodic_ticket_condition_checks_both_status_and_type(): void
    {
        // Track if notify was called
        $notifyCalled = false;

        // Create mock customer
        $customer = Mockery::mock(Customer::class)->makePartial();
        $customer->id = 1;
        $customer->shouldReceive('notify')->andReturnUsing(function () use (&$notifyCalled) {
            $notifyCalled = true;
        });

        // Case: need_signature status but NOT periodic type - should NOT send
        $ticket1 = Mockery::mock(Ticket::class)->makePartial();
        $ticket1->id = 1;
        $ticket1->status = TicketStatusEnum::NEED_SIGNATURE;
        $ticket1->type = TicketTypeEnum::CLIENT_REQUEST; // Not periodic
        $ticket1->customer = $customer;

        $resolver = Mockery::mock(NotificationRecipientResolver::class);
        $resolver->shouldReceive('getTicketRecipients')->andReturn(new Collection);

        $listener = new SendTicketCreatedNotification($resolver);
        $listener->handle(new TicketRequested($ticket1, $customer));

        // Assert notify was NOT called because type is not periodic
        $this->assertFalse($notifyCalled, 'Customer should NOT receive notification when type is not periodic');
    }
}
