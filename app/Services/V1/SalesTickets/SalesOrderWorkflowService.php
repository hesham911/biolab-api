<?php

namespace App\Services\V1\SalesTickets;

use App\Enum\ProductSerialsStatusEnum;
use App\Enum\SalesOrderStatusEnum;
use App\Events\SalesOrderCreated;
use App\Events\SalesOrderStatusChanged;
use App\Models\ProductSerial;
use App\Models\SalesOrder;
use App\Models\SalesOrderEvent;
use App\Models\SalesOrderItem;
use App\Trait\ApiResponse;
use Illuminate\Support\Facades\DB;

class SalesOrderWorkflowService
{
    use ApiResponse;

    public function createFromDashboard(array $payload): SalesOrder
    {
        return DB::transaction(function () use ($payload) {
            $order = $this->newOrder($payload, 'dashboard');
            $this->attachItemsAndReserveSerials($order, $payload['items'] ?? []);
            $order->status = SalesOrderStatusEnum::TO_STORE;
            $order->store_assigned_at = now();
            $order->save();
            $this->log($order, null, $order->status->value, 'admin', $payload['created_by_id'] ?? null, 'Created from dashboard');

            // Fire created event
            event(new SalesOrderCreated($order));

            return $this->refreshed($order);
        });
    }

    public function createFromSeller(array $payload): SalesOrder
    {
        return DB::transaction(function () use ($payload) {
            $order = $this->newOrder($payload, 'seller');
            $this->attachItemsWithoutSerials($order, $payload['items'] ?? []);

            $type = $payload['type'] ?? null;

            if ($type === 'biolab') {
                $order->status = SalesOrderStatusEnum::TO_STORE;
                $order->store_assigned_at = now();
            } else {
                $order->status = SalesOrderStatusEnum::TO_EXHIBITION;
                $order->exhibition_assigned_at = $order->exhibition_id ? now() : null;
            }

            $order->save();

            $this->log(
                $order,
                null,
                $order->status->value,
                'seller',
                $payload['seller_id'] ?? null,
                $payload['notes'] ?? 'Created from seller app'
            );

            // Fire created event
            event(new SalesOrderCreated($order));

            return $this->refreshed($order);
        });
    }

    public function forwardToStore(SalesOrder $order, ?int $stockerId = null, ?string $note = null, $status = null): SalesOrder
    {

        return DB::transaction(function () use ($order, $stockerId, $note, $status) {
            $from = $order->status->value;
            $order->status = $status ?? SalesOrderStatusEnum::TO_STORE;

            // Never erase an existing assignment: an omitted stocker_id means
            // "unchanged", not "unassign". Entering TO_STORE without a stocker
            // would make the order invisible to every stocker app.
            if ($stockerId !== null) {
                $order->stocker_id = $stockerId;
            }

            // Only stamp the store hand-off when the order actually moves to
            // the store; holding an order is not a store assignment.
            if ($order->status === SalesOrderStatusEnum::TO_STORE) {
                $order->store_assigned_at = now();
            }

            $order->save();
            $this->log($order, $from, $order->status->value, 'exhibition', $order->exhibition_id, $note);

            // Fire status changed event
            event(new SalesOrderStatusChanged($order, $from, $order->status->value));

            return $this->refreshed($order);
        });
    }

    public function assignDelivery(SalesOrder $order, int $deliveryId, ?string $note = null, $status = null): SalesOrder
    {
        return DB::transaction(function () use ($order, $deliveryId, $note, $status) {
            $from = $order->status->value;
            $order->status = $status ?? SalesOrderStatusEnum::TO_DELIVERY;
            $order->delivery_id = $deliveryId;
            $order->delivery_assigned_at = now();
            $order->save();
            $this->log($order, $from, $order->status->value, 'stocker', $order->stocker_id, $note);

            // Fire status changed event
            event(new SalesOrderStatusChanged($order, $from, $order->status->value));

            return $this->refreshed($order);
        });
    }

    public function startDelivery(SalesOrder $order, ?string $note = null): SalesOrder
    {
        return DB::transaction(function () use ($order, $note) {
            $from = $order->status->value;
            $order->status = SalesOrderStatusEnum::OUT_FOR_DELIVERY;
            $order->out_for_delivery_at = now();
            $order->save();
            // serials -> SHIPPED
            foreach ($order->items as $item) {
                if ($item->product_serial_id) {
                    $this->setSerialStatus($item->product_serial_id, ProductSerialsStatusEnum::SHIPPED);
                }
            }
            $this->log($order, $from, $order->status->value, 'delivery', $order->delivery_id, $note);

            // Fire status changed event
            event(new SalesOrderStatusChanged($order, $from, $order->status->value));

            return $this->refreshed($order);
        });
    }

    public function completeDelivery(SalesOrder $order, ?string $note = null): SalesOrder
    {
        return DB::transaction(function () use ($order, $note) {
            $from = $order->status->value;
            $order->status = SalesOrderStatusEnum::DELIVERED;
            $order->delivered_at = now();
            $order->save();
            // serials -> DELIVERED
            foreach ($order->items as $item) {
                if ($item->product_serial_id) {
                    $this->setSerialStatus($item->product_serial_id, ProductSerialsStatusEnum::DELIVERED);
                }
            }
            $this->log($order, $from, $order->status->value, 'delivery', $order->delivery_id, $note);

            // Fire status changed event
            event(new SalesOrderStatusChanged($order, $from, $order->status->value));

            return $this->refreshed($order);
        });
    }

    public function hold(SalesOrder $order, string $reason): SalesOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $from = $order->status->value;
            $order->status = SalesOrderStatusEnum::ON_HOLD;
            $order->hold_reason = $reason;
            $order->save();
            $this->log($order, $from, $order->status->value, 'admin', null, $reason);

            // Fire status changed event
            event(new SalesOrderStatusChanged($order, $from, $order->status->value));

            return $this->refreshed($order);
        });
    }

    public function cancel(SalesOrder $order, string $reason): SalesOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $from = $order->status->value;
            $order->status = SalesOrderStatusEnum::CANCELLED;
            $order->cancel_reason = $reason;
            $order->save();
            // release serials back to AVAILABLE
            foreach ($order->items as $item) {
                if ($item->product_serial_id) {
                    $this->setSerialStatus($item->product_serial_id, ProductSerialsStatusEnum::AVAILABLE);
                }
            }
            $this->log($order, $from, $order->status->value, 'admin', null, $reason);

            // Fire status changed event
            event(new SalesOrderStatusChanged($order, $from, $order->status->value));

            return $this->refreshed($order);
        });
    }

    /**
     * Reload the order and every participant relation after a transition so
     * the API never serializes a stale in-memory model.
     */
    protected function refreshed(SalesOrder $order): SalesOrder
    {
        $order->refresh();

        return $order->loadParticipants()->load(['items.product', 'items.productSerial']);
    }

    // Helpers
    protected function newOrder(array $payload, string $source): SalesOrder
    {
        $code = $payload['code'] ?? $this->nextCode();
        $order = new SalesOrder;
        $order->fill([
            'code' => $code,
            'source' => $source,
            'type' => $payload['type'] ?? null,
            'customer_id' => $payload['customer_id'],
            'branch_id' => $payload['branch_id'] ?? null,
            'seller_id' => $payload['seller_id'] ?? null,
            'exhibition_id' => $payload['exhibition_id'] ?? null,
            'stocker_id' => $payload['stocker_id'] ?? null,
            'delivery_id' => $payload['delivery_id'] ?? null,
            'exhibition_assigned_at' => ($payload['exhibition_id'] ?? null) ? now() : null,
            'priority' => $payload['priority'] ?? 'normal',
            'notes' => $payload['notes'] ?? null,
            'requested_at' => now(),
        ]);

        // Set explicitly - `created_by_id` is intentionally not mass-assignable
        // so it can only ever come from the authenticated dashboard user.
        $order->created_by_id = $payload['created_by_id'] ?? null;

        $order->status = SalesOrderStatusEnum::NEW;
        $order->save();

        return $order;
    }

    protected function attachItemsWithoutSerials(SalesOrder $order, array $items): void
    {
        foreach ($items as $item) {
            SalesOrderItem::query()->create([
                'sales_order_id' => $order->id,
                'product_id' => $item['product_id'],
                'product_serial_id' => $item['product_serial_id'] ?? null,
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    protected function attachItemsAndReserveSerials(SalesOrder $order, array $items): void
    {
        foreach ($items as $item) {
            // Validate serial availability
            /** @var ProductSerial $serial */
            $serial = ProductSerial::query()->lockForUpdate()->findOrFail($item['product_serial_id']);
            if ($serial->status !== ProductSerialsStatusEnum::AVAILABLE->value) {
                $this->validationApiResponse('fail to create order', [__('products_serials.responses.unavailable')], 400);
            }

            SalesOrderItem::query()->create([
                'sales_order_id' => $order->id,
                'product_id' => $item['product_id'],
                'product_serial_id' => $serial->id,
                'notes' => $item['notes'] ?? null,
            ]);

            $this->setSerialStatus($serial->id, ProductSerialsStatusEnum::RESERVED);
        }
    }

    public function setSerialStatus(int $serialId, ProductSerialsStatusEnum $status): void
    {
        ProductSerial::query()->where('id', $serialId)->update(['status' => $status->value]);
    }

    protected function log(SalesOrder $order, ?string $from, string $to, string $actorType, ?int $actorId, ?string $note = null): void
    {
        SalesOrderEvent::query()->create([
            'sales_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }

    protected function nextCode(): string
    {
        $last = SalesOrder::query()->orderByDesc('id')->withTrashed()->value('code');
        $number = 1;
        if ($last && preg_match('/BLO-(\d{4})$/', $last, $m)) {
            $number = (int) $m[1] + 1;
        }

        return 'BLO-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
