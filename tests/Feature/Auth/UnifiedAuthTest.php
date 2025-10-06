<?php

namespace Tests\Feature\Auth;

use App\Enum\EmployeeTypeEnum;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Employee;
use App\Models\Engineer;
use App\Models\Exhibition;
use App\Models\Seller;
use App\Models\Stocker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class UnifiedAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @test */
    public function an_employee_can_login_with_email(): void
    {
        $employee = Employee::factory()->create(['type' => EmployeeTypeEnum::CUSTOMER->value]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => $employee->email,
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['token', 'employee']])
            ->assertJson(['data' => ['employee' => ['email' => $employee->email]]]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id'   => $employee->id,
            'tokenable_type' => Employee::class,
            'name'           => 'test-device',
            'abilities'      => '["customer"]',
        ]);
    }

    /** @test */
    public function an_employee_can_login_with_username(): void
    {
        $employee = Employee::factory()->create([
            'type'     => EmployeeTypeEnum::ENGINEER->value,
            'username' => 'test.engineer',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => 'test.engineer',
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['token', 'employee']])
            ->assertJson(['data' => ['employee' => ['username' => 'test.engineer']]]);
    }

    /** @test */
    public function an_employee_can_login_with_phone(): void
    {
        $delivery = Delivery::factory()->create();
        $employee = Employee::factory()->create([
            'type'            => EmployeeTypeEnum::DELIVERY->value,
            'employable_id'   => $delivery->id,
            'employable_type' => $delivery->getMorphClass(),
        ]);

        $phone = $delivery->phones()->create([
            'number'       => '+201234567890',
            'e164'        => '+201234567890',
            'country_code'=> '+20',
            'is_primary'  => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => '+201234567890',
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['data' => ['token', 'employee']])
            ->assertJson(['data' => ['employee' => ['email' => $employee->email]]]);
    }

    /** @test */
    public function it_returns_error_for_inactive_employee(): void
    {
        $employee = Employee::factory()->create([
            'type'      => EmployeeTypeEnum::SELLER->value,
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => $employee->email,
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertStatus(422)
            ->assertJson(['errors' => ['login' => [__('auth.account_inactive')]]]);
    }

    /** @test */
    public function it_returns_error_for_invalid_credentials(): void
    {
        $employee = Employee::factory()->create([
            'type' => EmployeeTypeEnum::STOCKER->value,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => $employee->email,
            'password' => 'wrong-password',
            'device'   => 'test-device',
        ]);

        $response->assertStatus(422)
            ->assertJson(['errors' => ['password' => [__('auth.password_incorrect')]]]);
    }

    /** @test */
    public function it_returns_error_for_non_existent_email(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => 'nonexistent@example.com',
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertStatus(422)
            ->assertJson(['errors' => ['login' => [__('auth.email_not_found')]]]);
    }

    /** @test */
    public function it_returns_error_for_non_existent_username(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => 'nonexistent.user',
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertStatus(422)
            ->assertJson(['errors' => ['login' => [__('auth.username_not_found')]]]);
    }

    /** @test */
    public function it_returns_error_for_non_existent_phone(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'login'    => '+201234567890',
            'password' => 'password',
            'device'   => 'test-device',
        ]);

        $response->assertStatus(422)
            ->assertJson(['errors' => ['login' => [__('auth.phone_not_found')]]]);
    }

    /** @test */
    public function an_employee_can_logout(): void
    {
        $employee = Employee::factory()->create(['type' => EmployeeTypeEnum::EXHIBITION->value]);
        $token = $employee->createToken('test-device')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout');

        $response->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id'   => $employee->id,
            'tokenable_type' => Employee::class,
        ]);
    }

    /** @test */
    public function an_employee_can_update_password(): void
    {
        $employee = Employee::factory()->create(['type' => EmployeeTypeEnum::CUSTOMER->value]);
        $token = $employee->createToken('test-device')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/password/update', [
                'current_password'          => 'password',
                'new_password'              => 'new-password',
                'new_password_confirmation' => 'new-password',
            ]);

        $response->assertOk();
        $this->assertTrue(Hash::check('new-password', $employee->fresh()->password));
    }

    /** @test */
    public function an_employee_can_request_password_reset(): void
    {
        $employee = Employee::factory()->create(['type' => EmployeeTypeEnum::ENGINEER->value]);

        $response = $this->postJson('/api/v1/auth/password/forgot', [
            'email' => $employee->email,
        ]);

        $response->assertOk();
        Notification::assertSentTo($employee, \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    /** @test */
    public function an_employee_can_reset_password(): void
    {
        $employee = Employee::factory()->create(['type' => EmployeeTypeEnum::SELLER->value]);
        $token = Password::broker('employees')->createToken($employee);

        $response = $this->postJson('/api/v1/auth/password/reset', [
            'token'                 => $token,
            'email'                 => $employee->email,
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertOk();
        $this->assertTrue(Hash::check('new-password', $employee->fresh()->password));
    }
}