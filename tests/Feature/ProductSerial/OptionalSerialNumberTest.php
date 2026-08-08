<?php

namespace Tests\Feature\ProductSerial;

use App\Enum\ProductSerialsStatusEnum;
use App\Enum\SalesOrderStatusEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\SalesOrder;
use App\Models\User;
use App\Notifications\V1\Serials\WarrantyExpiryReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\CreatesSalesOrderData;
use Tests\TestCase;

/**
 * The warehouse may register a physical unit that carries no printed serial
 * number. The unit stays uniquely identified by `product_serials.id`; blanks
 * are stored as NULL and never as an empty string.
 */
class OptionalSerialNumberTest extends TestCase
{
    use CreatesSalesOrderData, RefreshDatabase;

    private User $user;

    private Product $product;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['serial-create', 'serial-update', 'serial-show'] as $name) {
            Permission::query()->firstOrCreate(
                ['name' => $name, 'guard_name' => 'api'],
                ['slug_en' => $name, 'slug_ar' => $name]
            );
        }

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->givePermissionTo(['serial-create', 'serial-update', 'serial-show']);

        $this->branch = $this->makeBranch();

        $this->product = Product::query()->create([
            'name_en' => 'Analyzer',
            'name_ar' => 'محلل',
            'model' => 'AN-1',
            'description_en' => 'Test analyzer',
            'description_ar' => 'محلل تجريبي',
            'price' => 100,
            'is_active' => true,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'product_id' => $this->product->id,
            'warranty_start_at' => '2026-01-01',
            'warranty_end_at' => '2027-01-01',
            'operating_date' => '2026-01-01',
        ], $overrides);
    }

    private function storeSerial(array $overrides = [])
    {
        Sanctum::actingAs($this->user);

        return $this->postJson('/api/v1/dashboard/serials', $this->storePayload($overrides));
    }

    // ----------------------------------------------------------- 25-30. create

    public function test_create_without_a_serial_number_succeeds(): void
    {
        $response = $this->storeSerial()->assertStatus(201);

        $serial = ProductSerial::query()->findOrFail($response->json('data.id'));
        $this->assertNull($serial->serial_number);
    }

    public function test_create_with_an_explicit_null_serial_number_succeeds(): void
    {
        $response = $this->storeSerial(['serial_number' => null])->assertStatus(201);

        $this->assertNull(ProductSerial::query()->findOrFail($response->json('data.id'))->serial_number);
    }

    public function test_two_units_without_a_serial_number_can_coexist(): void
    {
        $first = $this->storeSerial()->assertStatus(201)->json('data.id');
        $second = $this->storeSerial()->assertStatus(201)->json('data.id');

        $this->assertNotSame($first, $second);
        $this->assertSame(2, ProductSerial::query()->whereNull('serial_number')->count());
    }

    public function test_blank_serial_input_is_normalized_to_null_and_never_stored_as_empty_string(): void
    {
        $first = $this->storeSerial(['serial_number' => ''])->assertStatus(201)->json('data.id');
        $second = $this->storeSerial(['serial_number' => '   '])->assertStatus(201)->json('data.id');

        foreach ([$first, $second] as $id) {
            $this->assertNull(ProductSerial::query()->findOrFail($id)->serial_number);
        }

        $this->assertSame(
            0,
            ProductSerial::query()->where('serial_number', '')->count(),
            'An empty string would collide with itself under the unique index.'
        );
    }

    public function test_duplicate_non_null_serial_number_is_still_rejected(): void
    {
        $this->storeSerial(['serial_number' => 'SN-DUP-1'])->assertStatus(201);

        $this->storeSerial(['serial_number' => 'sn-dup-1'])
            ->assertStatus(400)
            ->assertJsonPath('statusMessage', 'validation fail');

        $this->assertSame(1, ProductSerial::query()->where('serial_number', 'SN-DUP-1')->count());
    }

    public function test_serial_number_can_be_cleared_on_update(): void
    {
        $serial = ProductSerial::query()->create([
            'product_id' => $this->product->id,
            'serial_number' => 'SN-CLEARABLE',
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
        ]);

        Sanctum::actingAs($this->user);
        $this->postJson("/api/v1/dashboard/serials/{$serial->id}", ['serial_number' => ''])
            ->assertSuccessful();

        $this->assertNull($serial->refresh()->serial_number);
    }

    // -------------------------------------------------------- 31-34. downstream

    public function test_full_sales_workflow_runs_with_a_serial_less_unit(): void
    {
        $seller = $this->makeSeller('Ahmed Seller', $this->branch);
        $stocker = $this->makeStocker('Main Stock', $this->branch);
        $delivery = $this->makeDelivery('Mohamed Delivery', $this->branch);
        $customer = $this->makeCustomer('Wafa Client');

        $serial = ProductSerial::query()->create([
            'product_id' => $this->product->id,
            'branch_id' => $this->branch->id,
            'serial_number' => null,
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
            'is_blocked' => false,
        ]);

        // Seller creates the order.
        Sanctum::actingAs($this->employeeOf($seller), ['seller']);
        $orderId = $this->postJson('/api/v1/sellers/sales-tickets', [
            'customer_id' => $customer->id,
            'branch_id' => $this->branch->id,
            'type' => 'biolab',
            'stocker_id' => $stocker->id,
            'items' => [['product_id' => $this->product->id]],
        ])->assertStatus(201)->json('data.id');

        $order = SalesOrder::query()->findOrFail($orderId);

        // Stocker reserves the serial-less unit and forwards it to delivery.
        Sanctum::actingAs($this->employeeOf($stocker), ['stocker']);
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/assign-serials", [
            'items' => [[
                'id' => $order->items()->first()->id,
                'product_serial_id' => $serial->id,
            ]],
        ])->assertOk();

        $this->assertSame(ProductSerialsStatusEnum::RESERVED->value, $serial->refresh()->status);

        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/forward-to-delivery", [
            'delivery_id' => $delivery->id,
        ])->assertOk();

        // Delivery ships and delivers it.
        Sanctum::actingAs($this->employeeOf($delivery), ['delivery']);
        $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/start")->assertOk();
        $this->assertSame(ProductSerialsStatusEnum::SHIPPED->value, $serial->refresh()->status);

        $response = $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/complete")->assertOk();

        $this->assertSame(SalesOrderStatusEnum::DELIVERED->value, $response->json('data.status'));
        $this->assertSame(ProductSerialsStatusEnum::DELIVERED->value, $serial->refresh()->status);

        // The item is still addressable and printable without a serial number.
        $this->assertNull($response->json('data.items.0.serial.serial_number'));
        $this->assertSame($serial->id, $response->json('data.items.0.serial.id'));
        $this->assertSame('#'.$serial->id, $response->json('data.items.0.serial.display_label'));
    }

    public function test_serial_picker_returns_a_usable_display_label(): void
    {
        $stocker = $this->makeStocker('Main Stock', $this->branch);

        $withSerial = ProductSerial::query()->create([
            'product_id' => $this->product->id,
            'branch_id' => $this->branch->id,
            'serial_number' => 'SN-VISIBLE',
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
            'is_blocked' => false,
        ]);

        $withoutSerial = ProductSerial::query()->create([
            'product_id' => $this->product->id,
            'branch_id' => $this->branch->id,
            'serial_number' => null,
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
            'is_blocked' => false,
        ]);

        Sanctum::actingAs($this->employeeOf($stocker), ['stocker']);
        $rows = collect($this->getJson("/api/v1/stock/products/serials/{$this->product->id}")->assertOk()->json('data'));

        $this->assertSame('SN-VISIBLE', $rows->firstWhere('id', $withSerial->id)['display_label']);

        $blank = $rows->firstWhere('id', $withoutSerial->id);
        $this->assertNull($blank['serial_number'], 'The original field must be preserved.');
        $this->assertSame('#'.$withoutSerial->id, $blank['display_label']);
    }

    public function test_resources_and_reports_do_not_break_on_a_null_serial(): void
    {
        $serial = ProductSerial::query()->create([
            'product_id' => $this->product->id,
            'branch_id' => $this->branch->id,
            'serial_number' => null,
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
        ]);

        Sanctum::actingAs($this->user);

        $this->getJson("/api/v1/dashboard/serials/{$serial->id}")
            ->assertOk()
            ->assertJsonPath('data.serial_number', null)
            ->assertJsonPath('data.display_label', '#'.$serial->id);

        $row = app(\App\Services\V1\Reports\ReportQueryService::class)
            ->transformCustomerDeviceRow($serial->fresh());

        $this->assertSame('N/A', $row['serial_no']);
    }

    public function test_warranty_reminder_never_renders_a_blank_serial(): void
    {
        $serial = ProductSerial::query()->create([
            'product_id' => $this->product->id,
            'serial_number' => null,
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
            'warranty_start_at' => now()->subYear(),
            'warranty_end_at' => now()->addDay(),
        ]);

        $notification = new WarrantyExpiryReminderNotification($serial->fresh(['product']), 1);
        $payload = $notification->toArray(new Customer);

        $this->assertStringContainsString('#'.$serial->id, $payload['body']);
        $this->assertStringNotContainsString('س/ن: )', $payload['body']);
    }
}
