<?php

namespace Tests\Feature\ProductSerial;

use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UpdateProductSerialTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::create([
            'name' => 'serial-update',
            'slug_en' => 'Update Serial',
            'slug_ar' => 'تعديل سيريال',
            'guard_name' => 'api',
        ]);

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->givePermissionTo('serial-update');

        $this->product = Product::create([
            'name_en' => 'Test Product',
            'name_ar' => 'منتج تجريبي',
            'description_en' => 'Test description',
            'description_ar' => 'وصف تجريبي',
            'price' => 100,
            'is_active' => true,
        ]);
    }

    public function test_can_update_serial_not_linked_to_customer(): void
    {
        $serial = ProductSerial::create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-FREE-001',
            'organization_id' => null,
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson("/api/v1/dashboard/serials/{$serial->id}", [
            'serial_number' => 'SN-FREE-UPDATED',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('product_serials', ['serial_number' => 'SN-FREE-UPDATED']);
    }

    public function test_cannot_update_serial_linked_to_customer(): void
    {
        $orgType = OrganizationType::create([
            'name_en' => 'Test Type',
            'name_ar' => 'نوع تجريبي',
            'code' => 'TEST',
            'is_active' => true,
        ]);

        $organization = Organization::create([
            'name_en' => 'Test Org',
            'name_ar' => 'منظمة تجريبية',
            'type_id' => $orgType->id,
            'is_active' => true,
        ]);

        $serial = ProductSerial::create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-LINKED-001',
            'organization_id' => $organization->id,
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson("/api/v1/dashboard/serials/{$serial->id}", [
            'serial_number' => 'SN-LINKED-HACKED',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('product_serials', ['serial_number' => 'SN-LINKED-HACKED']);
    }
}
