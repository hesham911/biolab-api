<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Engineer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnsureUserIsActiveTest extends TestCase
{
    use RefreshDatabase;

    // ── Dashboard (User model) ─────────────────────────────────────────────

    public function test_active_dashboard_user_can_access_protected_routes(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/dashboard/my-profile/');

        $response->assertStatus(200);
    }

    public function test_inactive_dashboard_user_gets_401(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/dashboard/my-profile/');

        $response->assertStatus(401)
            ->assertJsonPath('statusMessage', 'error');
    }

    public function test_inactive_dashboard_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive@test.com',
            'password' => bcrypt('password'),
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/v1/dashboard/login', [
            'login' => 'inactive@test.com',
            'password' => 'password',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('statusMessage', 'error');
    }

    public function test_active_dashboard_user_can_login(): void
    {
        User::factory()->create([
            'email' => 'active@test.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/dashboard/login', [
            'login' => 'active@test.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200);
    }

    // ── Token Revocation ───────────────────────────────────────────────────

    public function test_deactivating_user_revokes_all_tokens(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->createToken('test-token');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $action = new \App\Actions\ToggleActive;
        $action->set($user, false);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_reactivating_user_does_not_create_tokens(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $action = new \App\Actions\ToggleActive;
        $action->set($user, true);

        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    // ── Mobile App (Employee → Engineer) ──────────────────────────────────

    public function test_inactive_employee_gets_401_on_mobile_route(): void
    {
        $engineer = Engineer::factory()->create(['is_active' => true]);
        $employee = Employee::create([
            'name' => 'Test Engineer',
            'username' => 'test_eng_inactive',
            'email' => 'inactive_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $engineer->id,
            'is_active' => false,
        ]);

        Sanctum::actingAs($employee, ['engineer']);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(401)
            ->assertJsonPath('statusMessage', 'error');
    }

    public function test_employee_with_inactive_employable_gets_401(): void
    {
        $engineer = Engineer::factory()->create(['is_active' => false]);
        $employee = Employee::create([
            'name' => 'Test Engineer',
            'username' => 'test_eng_inactive_emp',
            'email' => 'inactive_emp@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $engineer->id,
            'is_active' => true,
        ]);

        Sanctum::actingAs($employee, ['engineer']);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(401)
            ->assertJsonPath('statusMessage', 'error');
    }

    public function test_fully_active_employee_can_access_route(): void
    {
        $engineer = Engineer::factory()->create(['is_active' => true]);
        $employee = Employee::create([
            'name' => 'Test Engineer',
            'username' => 'test_eng_active',
            'email' => 'active_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $engineer->id,
            'is_active' => true,
        ]);

        Sanctum::actingAs($employee, ['engineer']);

        $response = $this->getJson('/api/v1/auth/me');

        $response->assertStatus(200);
    }
}
