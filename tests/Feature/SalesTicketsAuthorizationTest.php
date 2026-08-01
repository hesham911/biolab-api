<?php

namespace Tests\Feature;

use App\Enum\AdminTypesEnum;
use App\Enum\SalesOrderStatusEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesSalesOrderData;
use Tests\TestCase;

/**
 * Record-level authorization. Route-model binding must never grant access to
 * an order the authenticated principal is not linked to.
 */
class SalesTicketsAuthorizationTest extends TestCase
{
    use CreatesSalesOrderData, RefreshDatabase;

    private Branch $branch;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = $this->makeBranch();
        $this->customer = $this->makeCustomer();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeOrder(array $attributes = []): SalesOrder
    {
        return SalesOrder::query()->create(array_merge([
            'code' => 'BLO-'.str()->random(6),
            'source' => 'seller',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'status' => SalesOrderStatusEnum::TO_STORE,
            'requested_at' => now(),
        ], $attributes));
    }

    public function test_seller_cannot_read_another_sellers_order(): void
    {
        $owner = $this->makeSeller('Owner Seller', $this->branch);
        $intruder = $this->makeSeller('Intruder Seller', $this->branch);

        $order = $this->makeOrder(['seller_id' => $owner->id]);

        Sanctum::actingAs($this->employeeOf($intruder), ['seller']);
        $this->getJson("/api/v1/sellers/sales-tickets/{$order->id}")->assertStatus(403);

        Sanctum::actingAs($this->employeeOf($owner), ['seller']);
        $this->getJson("/api/v1/sellers/sales-tickets/{$order->id}")->assertOk();
    }

    public function test_exhibition_cannot_forward_another_exhibitions_order(): void
    {
        $owner = $this->makeExhibition('Owner Exhibition', $this->branch);
        $intruder = $this->makeExhibition('Intruder Exhibition', $this->branch);
        $stocker = $this->makeStocker('Stock', $this->branch);

        $order = $this->makeOrder([
            'exhibition_id' => $owner->id,
            'status' => SalesOrderStatusEnum::TO_EXHIBITION,
        ]);

        Sanctum::actingAs($this->employeeOf($intruder), ['exhibition']);
        $this->postJson("/api/v1/exhibitions/sales-tickets/{$order->id}/forward-to-store", [
            'stocker_id' => $stocker->id,
            'status' => 'to_store',
        ])->assertStatus(403);

        $this->assertSame(SalesOrderStatusEnum::TO_EXHIBITION, $order->fresh()->status);
    }

    public function test_stocker_cannot_change_another_stockers_order(): void
    {
        $owner = $this->makeStocker('Owner Stock', $this->branch);
        $intruder = $this->makeStocker('Intruder Stock', $this->branch);
        $delivery = $this->makeDelivery('Driver', $this->branch);

        $order = $this->makeOrder(['stocker_id' => $owner->id]);

        Sanctum::actingAs($this->employeeOf($intruder), ['stocker']);
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/forward-to-delivery", [
            'delivery_id' => $delivery->id,
        ])->assertStatus(403);

        $this->assertNull($order->fresh()->delivery_id);
    }

    public function test_stocker_cannot_assign_serials_on_another_stockers_order(): void
    {
        $owner = $this->makeStocker('Owner Stock', $this->branch);
        $intruder = $this->makeStocker('Intruder Stock', $this->branch);

        $order = $this->makeOrder(['stocker_id' => $owner->id]);
        $serial = $this->makeProductSerial($this->branch);
        $item = $order->items()->create([
            'product_id' => $serial->product_id,
            'product_serial_id' => null,
        ]);

        Sanctum::actingAs($this->employeeOf($intruder), ['stocker']);
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/assign-serials", [
            'items' => [['id' => $item->id, 'product_serial_id' => $serial->id]],
        ])->assertStatus(403);

        $this->assertNull($item->fresh()->product_serial_id);
    }

    public function test_delivery_cannot_complete_another_delivery_agents_order(): void
    {
        $owner = $this->makeDelivery('Owner Driver', $this->branch);
        $intruder = $this->makeDelivery('Intruder Driver', $this->branch);

        $order = $this->makeOrder([
            'delivery_id' => $owner->id,
            'status' => SalesOrderStatusEnum::OUT_FOR_DELIVERY,
        ]);

        Sanctum::actingAs($this->employeeOf($intruder), ['delivery']);
        $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/complete")->assertStatus(403);
        $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/start")->assertStatus(403);

        $this->assertSame(SalesOrderStatusEnum::OUT_FOR_DELIVERY, $order->fresh()->status);
    }

    public function test_branch_admin_cannot_read_an_order_from_another_branch(): void
    {
        $otherBranch = $this->makeBranch('Other Branch');
        $order = $this->makeOrder(['branch_id' => $otherBranch->id]);

        $branchAdmin = $this->makeDashboardUser(
            ['sales-ticket-show'],
            $this->branch,
            AdminTypesEnum::BranchADMIN->value
        );

        Sanctum::actingAs($branchAdmin);
        $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")->assertStatus(403);

        // ...but can read one inside its own branch.
        $ownOrder = $this->makeOrder(['branch_id' => $this->branch->id]);
        $this->getJson("/api/v1/dashboard/sales-tickets/{$ownOrder->id}")->assertOk();
    }

    public function test_branch_admin_cannot_delete_or_assign_delivery_outside_its_branch(): void
    {
        $otherBranch = $this->makeBranch('Other Branch');
        $delivery = $this->makeDelivery('Driver', $otherBranch);
        $order = $this->makeOrder(['branch_id' => $otherBranch->id]);

        $branchAdmin = $this->makeDashboardUser(
            ['sales-ticket-show', 'sales-ticket-assign-delivery', 'sales-ticket-delete'],
            $this->branch,
            AdminTypesEnum::BranchADMIN->value
        );

        Sanctum::actingAs($branchAdmin);

        $this->postJson("/api/v1/dashboard/sales-tickets/{$order->id}/assign-delivery", [
            'delivery_id' => $delivery->id,
        ])->assertStatus(403);

        $this->deleteJson("/api/v1/dashboard/sales-tickets/{$order->id}")->assertStatus(403);

        $this->assertNull($order->fresh()->delivery_id);
        $this->assertNotSoftDeleted($order);
    }

    public function test_dashboard_permissions_are_still_enforced(): void
    {
        $order = $this->makeOrder();
        $user = $this->makeDashboardUser([]);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/dashboard/sales-tickets')->assertStatus(403);
        $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")->assertStatus(403);
    }

    public function test_sales_reports_require_permission_and_respect_branch_scope(): void
    {
        $otherBranch = $this->makeBranch('Other Branch');
        $this->makeOrder(['branch_id' => $otherBranch->id]);
        $this->makeOrder(['branch_id' => $this->branch->id]);

        $withoutPermission = $this->makeDashboardUser([]);
        Sanctum::actingAs($withoutPermission);
        $this->getJson('/api/v1/dashboard/sales-tickets/reports/status-summary')->assertStatus(403);
        $this->getJson('/api/v1/dashboard/sales-tickets/reports/timeline')->assertStatus(403);
        $this->getJson('/api/v1/dashboard/sales-tickets/reports/cycle-time')->assertStatus(403);

        $branchAdmin = $this->makeDashboardUser(
            ['sales-ticket-show'],
            $this->branch,
            AdminTypesEnum::BranchADMIN->value
        );

        Sanctum::actingAs($branchAdmin);
        $this->getJson('/api/v1/dashboard/sales-tickets/reports/status-summary')
            ->assertOk()
            // Only the in-branch order is counted.
            ->assertJsonPath('data.in_progress', 1);
    }
}
