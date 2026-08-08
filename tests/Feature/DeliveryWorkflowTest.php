<?php

namespace Tests\Feature;

use App\Enum\DeliveryFailureReasonEnum;
use App\Enum\ProductSerialsStatusEnum;
use App\Enum\SalesOrderStatusEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductSerial;
use App\Models\SalesOrder;
use App\Models\SalesOrderEvent;
use App\Models\Seller;
use App\Models\Stocker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesSalesOrderData;
use Tests\TestCase;

/**
 * Delivery state machine: transition guards, the "not delivered" outcome and
 * the server-derived delivery timer.
 */
class DeliveryWorkflowTest extends TestCase
{
    use CreatesSalesOrderData, RefreshDatabase;

    private Branch $branch;

    private Seller $seller;

    private Stocker $stocker;

    private Delivery $delivery;

    private Delivery $otherDelivery;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = $this->makeBranch();
        $this->seller = $this->makeSeller('Ahmed Seller', $this->branch);
        $this->stocker = $this->makeStocker('Main Stock', $this->branch);
        $this->delivery = $this->makeDelivery('Mohamed Delivery', $this->branch);
        $this->otherDelivery = $this->makeDelivery('Sayed Delivery', $this->branch);
        $this->customer = $this->makeCustomer('Wafa Client');
    }

    // ---------------------------------------------------------------- helpers

    private function actAsDelivery(?Delivery $delivery = null): void
    {
        Sanctum::actingAs($this->employeeOf($delivery ?? $this->delivery), ['delivery']);
    }

    private function actAsStocker(): void
    {
        Sanctum::actingAs($this->employeeOf($this->stocker), ['stocker']);
    }

    /**
     * Build an order that is assigned to the delivery employee with a real
     * serial attached, exactly as the stocker flow leaves it.
     */
    private function orderReadyForDelivery(): SalesOrder
    {
        $serial = $this->makeProductSerial($this->branch);

        $order = SalesOrder::query()->create([
            'code' => 'BLO-'.str()->random(6),
            'source' => 'seller',
            'type' => 'biolab',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'seller_id' => $this->seller->id,
            'stocker_id' => $this->stocker->id,
            'delivery_id' => $this->delivery->id,
            'status' => SalesOrderStatusEnum::TO_DELIVERY,
            'priority' => 'normal',
            'requested_at' => now()->subHours(2),
            'delivery_assigned_at' => now()->subHour(),
        ]);

        $order->items()->create([
            'product_id' => $serial->product_id,
            'product_serial_id' => $serial->id,
        ]);

        $serial->update(['status' => ProductSerialsStatusEnum::RESERVED->value]);

        return $order->refresh();
    }

    private function firstSerialOf(SalesOrder $order): ProductSerial
    {
        return ProductSerial::query()->findOrFail($order->items()->first()->product_serial_id);
    }

    private function start(SalesOrder $order, array $payload = [])
    {
        return $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/start", $payload);
    }

    private function complete(SalesOrder $order, array $payload = [])
    {
        return $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/complete", $payload);
    }

    private function failDelivery(SalesOrder $order, array $payload = [])
    {
        return $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/fail", $payload);
    }

    // --------------------------------------------------- 1-6. transition guards

    public function test_start_from_to_delivery_succeeds(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)
            ->assertOk()
            ->assertJsonPath('data.status', SalesOrderStatusEnum::OUT_FOR_DELIVERY->value);

        $this->assertSame(
            ProductSerialsStatusEnum::SHIPPED->value,
            $this->firstSerialOf($order)->status
        );
    }

    public function test_repeated_start_is_rejected(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $this->start($order)->assertStatus(422);

        $this->assertSame(SalesOrderStatusEnum::OUT_FOR_DELIVERY, $order->refresh()->status);
        $this->assertSame(
            1,
            SalesOrderEvent::query()
                ->where('sales_order_id', $order->id)
                ->where('to_status', SalesOrderStatusEnum::OUT_FOR_DELIVERY->value)
                ->count()
        );
    }

    public function test_start_from_delivered_is_rejected(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $this->complete($order)->assertOk();

        $this->start($order)->assertStatus(422);

        $this->assertSame(SalesOrderStatusEnum::DELIVERED, $order->refresh()->status);
    }

    public function test_complete_from_out_for_delivery_succeeds(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $this->complete($order)
            ->assertOk()
            ->assertJsonPath('data.status', SalesOrderStatusEnum::DELIVERED->value);

        $this->assertSame(
            ProductSerialsStatusEnum::DELIVERED->value,
            $this->firstSerialOf($order)->status
        );
    }

    public function test_repeated_complete_is_rejected(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $this->complete($order)->assertOk();

        $this->complete($order)->assertStatus(422);

        $this->assertSame(
            1,
            SalesOrderEvent::query()
                ->where('sales_order_id', $order->id)
                ->where('to_status', SalesOrderStatusEnum::DELIVERED->value)
                ->count()
        );
    }

    public function test_complete_from_to_delivery_is_rejected(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->complete($order)->assertStatus(422);

        $this->assertSame(SalesOrderStatusEnum::TO_DELIVERY, $order->refresh()->status);
        $this->assertNull($order->delivered_at);
    }

    public function test_another_delivery_employee_cannot_act_on_the_order(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery($this->otherDelivery);
        $this->start($order)->assertStatus(403);

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $this->actAsDelivery($this->otherDelivery);
        $this->complete($order)->assertStatus(403);
        $this->failDelivery($order, ['reason' => DeliveryFailureReasonEnum::CustomerUnavailable->value])
            ->assertStatus(403);

        $this->assertSame(SalesOrderStatusEnum::OUT_FOR_DELIVERY, $order->refresh()->status);
    }

    // ----------------------------------------------------- 7-18. failed delivery

    public function test_fail_from_out_for_delivery_succeeds(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $this->failDelivery($order, [
            'reason' => DeliveryFailureReasonEnum::CustomerRefused->value,
            'note' => 'Called the customer multiple times',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', SalesOrderStatusEnum::DELIVERY_FAILED->value)
            ->assertJsonPath('data.delivery_failure_reason', DeliveryFailureReasonEnum::CustomerRefused->value)
            ->assertJsonPath('data.delivery_failure_reason_label', DeliveryFailureReasonEnum::CustomerRefused->label());

        $order->refresh();
        $this->assertSame(DeliveryFailureReasonEnum::CustomerRefused, $order->delivery_failure_reason);
        $this->assertNotNull($order->delivery_failed_at);
    }

    public function test_fail_requires_a_reason(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $this->failDelivery($order, ['note' => 'no reason given'])
            ->assertStatus(400)
            ->assertJsonPath('statusMessage', 'validation fail');

        $this->assertSame(SalesOrderStatusEnum::OUT_FOR_DELIVERY, $order->refresh()->status);
    }

    public function test_fail_rejects_an_unknown_reason(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $this->failDelivery($order, ['reason' => 'ran_out_of_fuel'])->assertStatus(400);

        $this->assertSame(SalesOrderStatusEnum::OUT_FOR_DELIVERY, $order->refresh()->status);
    }

    public function test_fail_logs_an_event_carrying_the_note(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $this->failDelivery($order, [
            'reason' => DeliveryFailureReasonEnum::WrongAddress->value,
            'note' => 'Building does not exist',
        ])->assertOk();

        $event = SalesOrderEvent::query()
            ->where('sales_order_id', $order->id)
            ->where('to_status', SalesOrderStatusEnum::DELIVERY_FAILED->value)
            ->firstOrFail();

        $this->assertSame(SalesOrderStatusEnum::OUT_FOR_DELIVERY->value, $event->from_status);
        $this->assertSame('delivery', $event->actor_type);
        $this->assertSame($this->delivery->id, (int) $event->actor_id);
        $this->assertSame('Building does not exist', $event->note);
    }

    public function test_failed_delivery_keeps_the_assignment_and_the_inventory_state(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $this->failDelivery($order, ['reason' => DeliveryFailureReasonEnum::Unreachable->value])->assertOk();

        $order->refresh();
        $this->assertSame($this->delivery->id, (int) $order->delivery_id);

        // The units are physically still with the delivery employee: they must
        // never go back on sale because an attempt failed.
        $this->assertSame(
            ProductSerialsStatusEnum::SHIPPED->value,
            $this->firstSerialOf($order)->status
        );
    }

    public function test_failed_at_is_generated_by_the_server(): void
    {
        $order = $this->orderReadyForDelivery();
        $serverNow = Carbon::parse('2026-08-08 15:47:00');
        Carbon::setTestNow($serverNow);

        $this->actAsDelivery();
        $this->start($order)->assertOk();

        $clientClaim = '2001-01-01 00:00:00';
        $this->failDelivery($order, [
            'reason' => DeliveryFailureReasonEnum::Other->value,
            'delivery_failed_at' => $clientClaim,
            'failed_at' => $clientClaim,
        ])->assertOk();

        $order->refresh();
        $this->assertTrue($serverNow->equalTo($order->delivery_failed_at));

        Carbon::setTestNow();
    }

    public function test_fail_from_an_invalid_status_is_rejected(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->failDelivery($order, ['reason' => DeliveryFailureReasonEnum::Other->value])
            ->assertStatus(422);

        $this->assertSame(SalesOrderStatusEnum::TO_DELIVERY, $order->refresh()->status);
        $this->assertNull($order->delivery_failed_at);
    }

    public function test_failed_order_can_be_reassigned_through_the_existing_flow(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $this->failDelivery($order, ['reason' => DeliveryFailureReasonEnum::CustomerUnavailable->value])->assertOk();

        $this->actAsStocker();
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/forward-to-delivery", [
            'delivery_id' => $this->otherDelivery->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', SalesOrderStatusEnum::TO_DELIVERY->value);

        $order->refresh();
        $this->assertSame($this->otherDelivery->id, (int) $order->delivery_id);
        $this->assertNotNull($order->delivery_assigned_at);
        $this->assertNull($order->delivery_failure_reason);

        // The new employee can run the delivery to completion.
        $this->actAsDelivery($this->otherDelivery);
        $this->start($order)->assertOk();
        $this->complete($order)->assertOk();

        $this->assertSame(SalesOrderStatusEnum::DELIVERED, $order->refresh()->status);
    }

    public function test_same_employee_can_retry_a_failed_delivery_and_history_is_preserved(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $this->failDelivery($order, [
            'reason' => DeliveryFailureReasonEnum::CustomerUnavailable->value,
            'note' => 'First attempt',
        ])->assertOk();

        $this->start($order)
            ->assertOk()
            ->assertJsonPath('data.status', SalesOrderStatusEnum::OUT_FOR_DELIVERY->value);
        $this->complete($order)->assertOk();

        $this->assertSame(SalesOrderStatusEnum::DELIVERED, $order->refresh()->status);

        // The failed attempt is still in the timeline.
        $failureEvents = SalesOrderEvent::query()
            ->where('sales_order_id', $order->id)
            ->where('to_status', SalesOrderStatusEnum::DELIVERY_FAILED->value)
            ->get();

        $this->assertCount(1, $failureEvents);
        $this->assertSame('First attempt', $failureEvents->first()->note);

        $this->assertSame(
            2,
            SalesOrderEvent::query()
                ->where('sales_order_id', $order->id)
                ->where('to_status', SalesOrderStatusEnum::OUT_FOR_DELIVERY->value)
                ->count()
        );
    }

    // ------------------------------------------------------ 19-24. delivery timer

    public function test_running_delivery_reports_a_started_timer_without_a_duration(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $response = $this->start($order)->assertOk();

        $this->assertTrue($response->json('data.delivery_duration.is_running'));
        $this->assertNotNull($response->json('data.delivery_duration.started_at'));
        $this->assertNull($response->json('data.delivery_duration.ended_at'));
        $this->assertNull($response->json('data.delivery_duration.seconds'));
        $this->assertNull($response->json('data.delivery_duration.formatted'));
    }

    public function test_completed_delivery_reports_the_elapsed_seconds(): void
    {
        $order = $this->orderReadyForDelivery();

        Carbon::setTestNow(Carbon::parse('2026-08-08 15:00:00'));
        $this->actAsDelivery();
        $this->start($order)->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-08-08 15:47:00'));
        $response = $this->complete($order)->assertOk();

        $this->assertFalse($response->json('data.delivery_duration.is_running'));
        $this->assertSame(2820, $response->json('data.delivery_duration.seconds'));
        $this->assertSame('47 min', $response->json('data.delivery_duration.formatted'));
        $this->assertNotNull($response->json('data.delivery_duration.ended_at'));

        Carbon::setTestNow();
    }

    public function test_legacy_delivered_order_without_a_start_timestamp_returns_a_null_duration(): void
    {
        $order = $this->orderReadyForDelivery();
        $order->forceFill([
            'status' => SalesOrderStatusEnum::DELIVERED->value,
            'out_for_delivery_at' => null,
            'delivered_at' => now(),
        ])->save();

        $this->actAsDelivery();
        $response = $this->getJson('/api/v1/deliveries/sales-tickets')->assertOk();

        $duration = collect($response->json('data'))
            ->firstWhere('id', $order->id)['delivery_duration'];

        $this->assertNull($duration['started_at']);
        $this->assertNull($duration['ended_at']);
        $this->assertNull($duration['seconds'], 'A missing start timestamp must be null, never zero.');
        $this->assertFalse($duration['is_running']);
    }

    public function test_repeated_start_cannot_overwrite_the_attempt_start_timestamp(): void
    {
        $order = $this->orderReadyForDelivery();

        Carbon::setTestNow(Carbon::parse('2026-08-08 15:00:00'));
        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $originalStart = $order->refresh()->out_for_delivery_at;

        Carbon::setTestNow(Carbon::parse('2026-08-08 16:30:00'));
        $this->start($order)->assertStatus(422);

        $this->assertTrue($originalStart->equalTo($order->refresh()->out_for_delivery_at));

        Carbon::setTestNow();
    }

    public function test_client_supplied_timestamps_cannot_influence_the_duration(): void
    {
        $order = $this->orderReadyForDelivery();

        Carbon::setTestNow(Carbon::parse('2026-08-08 15:00:00'));
        $this->actAsDelivery();
        $this->start($order, [
            'out_for_delivery_at' => '2020-01-01 00:00:00',
            'started_at' => '2020-01-01 00:00:00',
        ])->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-08-08 15:10:00'));
        $response = $this->complete($order, [
            'delivered_at' => '2030-01-01 00:00:00',
            'ended_at' => '2030-01-01 00:00:00',
            'seconds' => 999999,
        ])->assertOk();

        $this->assertSame(600, $response->json('data.delivery_duration.seconds'));

        Carbon::setTestNow();
    }

    // ---------------------------------------------------------- 25-26. reports

    public function test_status_summary_exposes_failed_deliveries_separately(): void
    {
        $failed = $this->orderReadyForDelivery();
        $delivered = $this->orderReadyForDelivery();

        Carbon::setTestNow(Carbon::parse('2026-08-08 15:00:00'));
        $this->actAsDelivery();
        $this->start($failed)->assertOk();
        $this->failDelivery($failed, ['reason' => DeliveryFailureReasonEnum::Unreachable->value])->assertOk();

        $this->start($delivered)->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-08-08 15:30:00'));
        $this->complete($delivered)->assertOk();
        Carbon::setTestNow();

        Sanctum::actingAs($this->makeDashboardUser(['sales-ticket-show'], $this->branch));

        $this->getJson('/api/v1/dashboard/sales-tickets/reports/status-summary')
            ->assertOk()
            ->assertJsonPath('data.delivery_failed', 1)
            ->assertJsonPath('data.delivered', 1)
            ->assertJsonPath('data.out_for_delivery', 0);

        $rows = $this->getJson('/api/v1/dashboard/sales-tickets/reports/cycle-time')
            ->assertOk()
            ->json('data');

        $row = collect($rows)->firstWhere('code', $delivered->refresh()->code);
        $this->assertSame(30, $row['delivery_minutes']);
        $this->assertArrayHasKey('minutes', $row, 'The total cycle-time metric must be preserved.');
    }

    public function test_failed_delivery_is_not_reported_as_a_finished_duration(): void
    {
        $order = $this->orderReadyForDelivery();

        $this->actAsDelivery();
        $this->start($order)->assertOk();
        $response = $this->failDelivery($order, ['reason' => DeliveryFailureReasonEnum::Other->value])->assertOk();

        $this->assertFalse($response->json('data.delivery_duration.is_running'));
        $this->assertNull($response->json('data.delivery_duration.ended_at'));
        $this->assertNull($response->json('data.delivery_duration.seconds'));
    }
}
