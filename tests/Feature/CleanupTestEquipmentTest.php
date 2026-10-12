<?php

namespace Tests\Feature;

use App\Enum\ProductSerialsStatusEnum;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesSalesOrderData;
use Tests\TestCase;

/**
 * Covers `cleanup:test-equipment`, the one-time pre-production trim of the
 * product catalogue.
 *
 * The interesting property is that selection is positional: the command keeps
 * the first N rows of the dashboard `/products` page, which orders by `id desc`.
 * These tests therefore create products in a known order and assert on which
 * ids survive, never on a hard-coded manifest.
 */
class CleanupTestEquipmentTest extends TestCase
{
    use CreatesSalesOrderData, RefreshDatabase;

    private Organization $organization;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = $this->makeOrganization('Cleanup Org');
        $this->branch = $this->makeBranch('Cleanup Branch', $this->organization);
    }

    private function makeProduct(string $name): Product
    {
        return Product::query()->create([
            'name_en' => $name,
            'name_ar' => $name,
            'model' => 'M-'.str()->random(4),
            'description_en' => $name,
            'description_ar' => $name,
            'price' => 100,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeSerial(Product $product, array $attributes = []): ProductSerial
    {
        return ProductSerial::query()->create(array_merge([
            'product_id' => $product->id,
            'serial_number' => 'SN-'.str()->random(10),
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
            'is_blocked' => false,
        ], $attributes));
    }

    /**
     * @return list<Product> in creation order, so the last one is dashboard row 1
     */
    private function makeCatalogue(int $count): array
    {
        $products = [];

        for ($i = 1; $i <= $count; $i++) {
            $products[] = $this->makeProduct("Product {$i}");
        }

        return $products;
    }

    public function test_dashboard_ordering_is_id_descending_and_shared_with_the_controller(): void
    {
        $this->assertSame(
            'select * from `products` order by `id` desc',
            Product::query()->dashboardOrdered()->toSql()
        );

        $this->assertSame('id', Product::DASHBOARD_DEFAULT_SORT);
        $this->assertSame('desc', Product::DASHBOARD_DEFAULT_DIRECTION);
    }

    public function test_unknown_sort_parameters_fall_back_to_the_default(): void
    {
        $this->assertSame(
            'select * from `products` order by `id` desc',
            Product::query()->dashboardOrdered('price); drop table products; --', 'sideways')->toSql()
        );
    }

    public function test_dry_run_changes_nothing(): void
    {
        $products = $this->makeCatalogue(5);
        $serial = $this->makeSerial($products[0], [
            'organization_id' => $this->organization->id,
            'branch_id' => $this->branch->id,
            'status' => ProductSerialsStatusEnum::WORKING->value,
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 3, '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(5, Product::query()->count());
        $this->assertSame(1, ProductSerial::withTrashed()->count());
        $this->assertDatabaseHas('product_serials', [
            'id' => $serial->id,
            'organization_id' => $this->organization->id,
            'branch_id' => $this->branch->id,
            'status' => ProductSerialsStatusEnum::WORKING->value,
        ]);
    }

    public function test_keeps_exactly_the_first_n_dashboard_rows(): void
    {
        $products = $this->makeCatalogue(10);

        $this->artisan('cleanup:test-equipment', ['--keep' => 4, '--force' => true])
            ->assertExitCode(0);

        $survivors = Product::query()->dashboardOrdered()->pluck('id')->all();
        $expected = array_map(
            static fn (Product $p): int => $p->id,
            array_slice(array_reverse($products), 0, 4)
        );

        $this->assertSame($expected, $survivors);
    }

    public function test_deletes_serials_of_deleted_products_and_keeps_the_others(): void
    {
        $products = $this->makeCatalogue(4);
        $keptSerial = $this->makeSerial($products[3]);
        $doomedSerial = $this->makeSerial($products[0]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 2, '--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseHas('product_serials', ['id' => $keptSerial->id]);
        $this->assertDatabaseMissing('product_serials', ['id' => $doomedSerial->id]);
    }

    public function test_soft_deleted_serials_on_deleted_products_are_force_deleted(): void
    {
        $products = $this->makeCatalogue(3);
        $serial = $this->makeSerial($products[0]);
        $serial->delete();

        $this->assertSoftDeleted('product_serials', ['id' => $serial->id]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 2, '--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('product_serials', ['id' => $serial->id]);
    }

    public function test_retained_serials_lose_every_assignment_and_become_available(): void
    {
        $products = $this->makeCatalogue(2);
        $serial = $this->makeSerial($products[1], [
            'organization_id' => $this->organization->id,
            'branch_id' => $this->branch->id,
            'legacy_customer_id' => 4242,
            'status' => ProductSerialsStatusEnum::WORKING->value,
            'is_blocked' => true,
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 1, '--force' => true])
            ->assertExitCode(0);

        $serial->refresh();

        $this->assertNull($serial->organization_id);
        $this->assertNull($serial->branch_id);
        $this->assertNull($serial->legacy_customer_id);
        $this->assertSame(ProductSerialsStatusEnum::AVAILABLE->value, $serial->status);
        $this->assertFalse($serial->is_blocked);
    }

    public function test_retained_serial_dates_are_left_alone_unless_clear_dates_is_passed(): void
    {
        $products = $this->makeCatalogue(2);
        $serial = $this->makeSerial($products[1], [
            'operating_date' => '2026-01-01',
            'warranty_start_at' => '2026-01-01',
            'warranty_end_at' => '2028-01-01',
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 1, '--force' => true])
            ->assertExitCode(0);

        $serial->refresh();
        $this->assertNotNull($serial->operating_date);
        $this->assertNotNull($serial->warranty_end_at);

        $this->artisan('cleanup:test-equipment', ['--keep' => 1, '--force' => true, '--clear-dates' => true])
            ->assertExitCode(0);

        $serial->refresh();
        $this->assertNull($serial->operating_date);
        $this->assertNull($serial->warranty_start_at);
        $this->assertNull($serial->warranty_end_at);
    }

    public function test_aborts_when_a_doomed_serial_has_a_ticket(): void
    {
        $products = $this->makeCatalogue(3);
        $doomed = $this->makeSerial($products[0]);
        $customer = $this->makeCustomer();

        Ticket::query()->create([
            'customer_id' => $customer->id,
            'product_serial_id' => $doomed->id,
            'type' => 'client_request',
            'status' => 'complete',
            'priority' => 'normal',
            'requested_at' => now()->subYear(),
            'assigned_branch_id' => $this->branch->id,
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 2, '--force' => true])
            ->assertExitCode(1);

        $this->assertSame(3, Product::query()->count());
        $this->assertDatabaseHas('product_serials', ['id' => $doomed->id]);
    }

    public function test_aborts_when_a_doomed_serial_has_only_a_soft_deleted_ticket(): void
    {
        $products = $this->makeCatalogue(3);
        $doomed = $this->makeSerial($products[0]);
        $customer = $this->makeCustomer();

        $ticket = Ticket::query()->create([
            'customer_id' => $customer->id,
            'product_serial_id' => $doomed->id,
            'type' => 'client_request',
            'status' => 'complete',
            'priority' => 'normal',
            'requested_at' => now()->subYear(),
            'assigned_branch_id' => $this->branch->id,
        ]);
        $ticket->delete();

        $this->artisan('cleanup:test-equipment', ['--keep' => 2, '--force' => true])
            ->assertExitCode(1);

        $this->assertDatabaseHas('product_serials', ['id' => $doomed->id]);
    }

    public function test_aborts_when_a_doomed_serial_has_equipment_history(): void
    {
        $products = $this->makeCatalogue(3);
        $doomed = $this->makeSerial($products[0]);

        DB::table('equipment_history_cache')->insert([
            'product_serial_id' => $doomed->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 2, '--force' => true])
            ->assertExitCode(1);

        $this->assertDatabaseHas('product_serials', ['id' => $doomed->id]);
        $this->assertDatabaseHas('equipment_history_cache', ['product_serial_id' => $doomed->id]);
    }

    public function test_a_ticket_on_a_retained_serial_does_not_block_the_run(): void
    {
        $products = $this->makeCatalogue(3);
        $retained = $this->makeSerial($products[2]);
        $customer = $this->makeCustomer();

        $ticket = Ticket::query()->create([
            'customer_id' => $customer->id,
            'product_serial_id' => $retained->id,
            'type' => 'client_request',
            'status' => 'complete',
            'priority' => 'normal',
            'requested_at' => now()->subYear(),
            'assigned_branch_id' => $this->branch->id,
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 1, '--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseHas('product_serials', ['id' => $retained->id]);
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'product_serial_id' => $retained->id,
        ]);
    }

    public function test_aborts_when_keep_exceeds_the_catalogue_size(): void
    {
        $this->makeCatalogue(3);

        $this->artisan('cleanup:test-equipment', ['--keep' => 10, '--force' => true])
            ->assertExitCode(1);

        $this->assertSame(3, Product::query()->count());
    }

    public function test_rejects_a_non_positive_keep(): void
    {
        $this->makeCatalogue(3);

        $this->artisan('cleanup:test-equipment', ['--keep' => 0, '--force' => true])
            ->assertExitCode(1);

        $this->assertSame(3, Product::query()->count());
    }

    public function test_keeping_the_whole_catalogue_deletes_nothing_and_still_resets(): void
    {
        $products = $this->makeCatalogue(3);
        $serial = $this->makeSerial($products[0], [
            'organization_id' => $this->organization->id,
            'status' => ProductSerialsStatusEnum::RESERVED->value,
        ]);

        $this->artisan('cleanup:test-equipment', ['--keep' => 3, '--force' => true])
            ->assertExitCode(0);

        $this->assertSame(3, Product::query()->count());

        $serial->refresh();
        $this->assertNull($serial->organization_id);
        $this->assertSame(ProductSerialsStatusEnum::AVAILABLE->value, $serial->status);
    }

    public function test_products_outside_the_cut_are_hard_deleted(): void
    {
        $products = $this->makeCatalogue(3);
        $doomedId = $products[0]->id;

        $this->artisan('cleanup:test-equipment', ['--keep' => 2, '--force' => true])
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('products')->where('id', $doomedId)->count());
    }
}
