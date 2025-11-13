<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\ProductSerial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDuplicateTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_open_duplicate_ticket_for_same_equipment(): void
    {
        // Create customer and attach employee user
        $customer = Customer::factory()->create();
        $employee = Employee::factory()->create([
            'employable_type' => Customer::class,
            'employable_id' => $customer->id,
        ]);
        $token = $employee->createToken('test-device', ['customer'])->plainTextToken;

        // Create minimal product, branch and serial
        $product = Product::create([
            'name_en' => 'Device EN',
            'name_ar' => 'Device AR',
            'description_en' => 'desc en',
            'description_ar' => 'desc ar',
            'price' => 1000,
            'is_active' => true,
        ]);
        $branch = Branch::factory()->create();
        $serial = ProductSerial::create([
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'serial_number' => 'SN-TEST-001',
            'status' => 'available',
            'is_blocked' => false,
        ]);

        $payload = [
            'product_serial_id' => $serial->id,
            'alarm_code' => 'E100',
            'alarm_message' => 'Noise detected',
            'order_type' => 'normal',
            'priority' => 'normal',
        ];

        // First create should succeed
        $first = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/customers/tickets', $payload);
        $first->assertStatus(201);

        // Second create with same equipment should be blocked
        $second = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/customers/tickets', $payload);
        $second->assertStatus(422)
            ->assertJsonStructure(['errors' => ['product_serial_id']]);
    }
}


