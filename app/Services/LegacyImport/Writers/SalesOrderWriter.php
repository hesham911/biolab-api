<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\SalesOrder;
use Illuminate\Support\Facades\DB;

class SalesOrderWriter
{
    public function __construct(protected bool $isDryRun = false)
    {
    }

    public function createOrder(array $payload, int $legacyOrderId): ?SalesOrder
    {
        if ($this->isDryRun) {
            return null;
        }

        $order = SalesOrder::create($payload);

        // Track in import_state
        DB::table('import_state')->updateOrInsert(
            ['section' => 'sales_order_map'],
            [
                'id_map' => DB::raw("JSON_SET(COALESCE(id_map, '{}'), '$.\"{$legacyOrderId}\"', {$order->id})"),
                'updated_at' => now(),
                'created_at' => DB::raw('COALESCE(created_at, NOW())'),
            ]
        );

        return $order;
    }

    public function createEvent(int $orderId, array $payload): void
    {
        if ($this->isDryRun) {
            return;
        }

        DB::table('sales_order_events')->insert(array_merge($payload, [
            'sales_order_id' => $orderId,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function createItem(int $orderId, array $payload): void
    {
        if ($this->isDryRun) {
            return;
        }

        try {
            DB::table('sales_order_items')->insert(array_merge($payload, [
                'sales_order_id' => $orderId,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        } catch (\Exception $e) {
            // Ignore duplicate serial errors
        }
    }
}

