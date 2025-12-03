<?php

namespace Tests\Feature\Notifications;

use App\Events\TicketStatusChanged;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\V1\Tickets\TicketEventNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_user_can_get_unread_notifications(): void
    {
        // Create mock notifications
        $this->user->notify(new TicketEventNotification(
            Ticket::factory()->create(),
            'created'
        ));

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/dashboard/notifications/unread');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => [
                    '*' => ['id', 'type', 'title', 'body', 'created_at'],
                ],
            ]);
    }

    public function test_user_can_get_unread_count(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/dashboard/notifications/unread-count');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['count'],
            ]);
    }

    public function test_user_can_mark_notification_as_read(): void
    {
        $notification = $this->user->notifications()->create([
            'id' => \Illuminate\Support\Str::uuid(),
            'type' => 'test',
            'data' => ['title' => 'Test', 'body' => 'Test body'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/dashboard/notifications/{$notification->id}/read");

        $response->assertStatus(200);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_can_mark_all_as_read(): void
    {
        $this->user->notifications()->create([
            'id' => \Illuminate\Support\Str::uuid(),
            'type' => 'test',
            'data' => ['title' => 'Test 1', 'body' => 'Body 1'],
        ]);

        $this->user->notifications()->create([
            'id' => \Illuminate\Support\Str::uuid(),
            'type' => 'test',
            'data' => ['title' => 'Test 2', 'body' => 'Body 2'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/dashboard/notifications/read-all');

        $response->assertStatus(200);

        $this->assertEquals(0, $this->user->unreadNotifications()->count());
    }

    public function test_duplicate_status_changed_notifications_are_prevented(): void
    {
        $ticket = Ticket::factory()->create();
        $oldStatus = 'assign';
        $newStatus = 'accept';

        // Fire the event first time
        event(new TicketStatusChanged($ticket, $oldStatus, $newStatus));

        // Wait a moment to ensure different timestamps
        usleep(100000); // 0.1 seconds

        // Fire the same event again (simulating duplicate event fire)
        event(new TicketStatusChanged($ticket, $oldStatus, $newStatus));

        // Should only have one notification for the same status transition
        $notifications = $this->user->notifications()
            ->where('type', TicketEventNotification::class)
            ->where('data->entity_id', $ticket->id)
            ->where('data->event_type', 'status_changed')
            ->where('data->old_status', $oldStatus)
            ->where('data->new_status', $newStatus)
            ->get();

        $this->assertLessThanOrEqual(1, $notifications->count(), 'Duplicate status_changed notifications should be prevented');
    }

    public function test_duplicate_need_signature_notifications_are_prevented_for_customer(): void
    {
        $customer = Customer::factory()->create();
        $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

        // Fire the event first time
        event(new TicketStatusChanged($ticket, 'accept', 'need_signature'));

        // Wait a moment
        usleep(100000);

        // Fire the same event again
        event(new TicketStatusChanged($ticket, 'accept', 'need_signature'));

        // Should only have one need_signature notification
        $notifications = $customer->notifications()
            ->where('type', TicketEventNotification::class)
            ->where('data->entity_id', $ticket->id)
            ->where('data->event_type', 'need_signature')
            ->get();

        $this->assertLessThanOrEqual(1, $notifications->count(), 'Duplicate need_signature notifications should be prevented for customer');
    }
}
