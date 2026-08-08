<?php

use App\Enum\SalesOrderStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sales_orders.status` is a native MySQL ENUM, so a new case has to be added
 * by re-declaring the whole column. Raw SQL is used deliberately: the project
 * does not depend on doctrine/dbal (see the sales_order_items nullable
 * migration). Every existing value and the original default are preserved.
 */
return new class extends Migration
{
    /** The enum members as they existed before `delivery_failed` was added. */
    private const PREVIOUS_STATUSES = [
        'new',
        'to_exhibition',
        'to_store',
        'to_delivery',
        'out_for_delivery',
        'delivered',
        'on_hold',
        'cancelled',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('sales_orders') || ! $this->isMySql()) {
            return;
        }

        $this->redeclareStatusColumn(array_map(
            fn (SalesOrderStatusEnum $case): string => $case->value,
            SalesOrderStatusEnum::cases()
        ));
    }

    public function down(): void
    {
        if (! Schema::hasTable('sales_orders') || ! $this->isMySql()) {
            return;
        }

        // Shrinking a MySQL ENUM truncates any row still holding the removed
        // member. Refuse rather than silently destroying delivery history.
        $inUse = DB::table('sales_orders')
            ->where('status', SalesOrderStatusEnum::DELIVERY_FAILED->value)
            ->count();

        if ($inUse > 0) {
            throw new RuntimeException(
                "Cannot roll back: {$inUse} sales order(s) still use the 'delivery_failed' status. ".
                'Move them to another status before rolling this migration back.'
            );
        }

        $this->redeclareStatusColumn(self::PREVIOUS_STATUSES);
    }

    /**
     * @param  list<string>  $statuses
     */
    private function redeclareStatusColumn(array $statuses): void
    {
        $members = implode(',', array_map(fn (string $status): string => "'".$status."'", $statuses));

        DB::statement(
            "ALTER TABLE sales_orders MODIFY status ENUM({$members}) NOT NULL DEFAULT '".
            SalesOrderStatusEnum::NEW->value."'"
        );
    }

    private function isMySql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
