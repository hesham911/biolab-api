<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_user_can_register_device_token(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/devices/register', [
                'token' => 'test-fcm-token-12345',
                'platform' => 'android',
                'device_name' => 'Samsung Galaxy S21',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        $this->assertDatabaseHas('device_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $this->user->id,
            'token' => 'test-fcm-token-12345',
            'platform' => 'android',
        ]);
    }

    public function test_user_can_unregister_device_token(): void
    {
        $token = $this->user->registerDeviceToken(
            'test-fcm-token-to-remove',
            'ios',
            'iPhone 13'
        );

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson('/api/v1/devices/test-fcm-token-to-remove');

        $response->assertStatus(200);

        $this->assertDatabaseMissing('device_tokens', [
            'token' => 'test-fcm-token-to-remove',
        ]);
    }

    public function test_user_can_list_device_tokens(): void
    {
        $this->user->registerDeviceToken('token-1', 'android', 'Device 1');
        $this->user->registerDeviceToken('token-2', 'ios', 'Device 2');

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/devices');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_registering_a_token_owned_by_another_user_reassigns_it(): void
    {
        $otherUser = User::factory()->create();
        $otherUser->registerDeviceToken('shared-device-token', 'web', 'Shared Browser');

        $this->user->registerDeviceToken('shared-device-token', 'web', 'Shared Browser');

        $this->assertDatabaseCount('device_tokens', 1);
        $this->assertDatabaseHas('device_tokens', [
            'token' => 'shared-device-token',
            'tokenable_type' => User::class,
            'tokenable_id' => $this->user->id,
        ]);
    }
}
