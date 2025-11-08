<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\V1\Tickets\TicketEventNotification;
use App\Models\Ticket;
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
                    '*' => ['id', 'type', 'title', 'body', 'created_at']
                ]
            ]);
    }

    public function test_user_can_get_unread_count(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/dashboard/notifications/unread-count');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['count']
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
}

