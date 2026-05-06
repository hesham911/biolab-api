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

class AssignProductSerialTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Product $product;

    protected Organization $organization;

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
            'description_en' => 'desc',
            'description_ar' => 'وصف',
            'price' => 100,
            'is_active' => true,
        ]);

        $orgType = OrganizationType::create([
            'name_en' => 'Test Type',
            'name_ar' => 'نوع تجريبي',
            'code' => 'TEST',
            'is_active' => true,
        ]);

        $this->organization = Organization::create([
            'name_en' => 'Test Org',
            'name_ar' => 'منظمة تجريبية',
            'type_id' => $orgType->id,
            'is_active' => true,
        ]);
    }

    public function test_can_assign_unlinked_serial_to_organization(): void
    {
        $serial = ProductSerial::create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-ASSIGN-001',
            'organization_id' => null,
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson("/api/v1/dashboard/serials/{$serial->id}/assign", [
            'organization_id' => $this->organization->id,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('product_serials', [
            'id' => $serial->id,
            'organization_id' => $this->organization->id,
        ]);
    }

    public function test_cannot_assign_serial_already_linked_to_organization(): void
    {
        $orgType2 = OrganizationType::create([
            'name_en' => 'Type 2',
            'name_ar' => 'نوع 2',
            'code' => 'TEST2',
            'is_active' => true,
        ]);

        $otherOrg = Organization::create([
            'name_en' => 'Other Org',
            'name_ar' => 'منظمة أخرى',
            'type_id' => $orgType2->id,
            'is_active' => true,
        ]);

        $serial = ProductSerial::create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-TAKEN-001',
            'organization_id' => $otherOrg->id,
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->postJson("/api/v1/dashboard/serials/{$serial->id}/assign", [
            'organization_id' => $this->organization->id,
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('product_serials', [
            'id' => $serial->id,
            'organization_id' => $otherOrg->id,
        ]);
    }

    public function test_available_serials_filter_returns_only_unlinked(): void
    {
        Permission::create([
            'name' => 'serial-show',
            'slug_en' => 'Show Serial',
            'slug_ar' => 'عرض سيريال',
            'guard_name' => 'api',
        ]);
        $this->user->givePermissionTo('serial-show');

        ProductSerial::create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-FREE-001',
            'organization_id' => null,
        ]);

        ProductSerial::create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-TAKEN-002',
            'organization_id' => $this->organization->id,
        ]);

        Sanctum::actingAs($this->user);

        $response = $this->getJson("/api/v1/dashboard/serials/product/{$this->product->id}?available=1");

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('SN-FREE-001', $data[0]['serial_number']);
    }
}
