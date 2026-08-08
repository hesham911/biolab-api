<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Row-level snapshot of the current failed delivery attempt. The per-attempt
 * free-text note stays on `sales_order_events.note`, which already records one
 * row per transition, so no free-text column is added here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'delivery_failure_reason')) {
                $table->string('delivery_failure_reason')->nullable()->after('delivered_at');
            }

            if (! Schema::hasColumn('sales_orders', 'delivery_failed_at')) {
                $table->timestamp('delivery_failed_at')->nullable()->after('delivery_failure_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            if (Schema::hasColumn('sales_orders', 'delivery_failed_at')) {
                $table->dropColumn('delivery_failed_at');
            }

            if (Schema::hasColumn('sales_orders', 'delivery_failure_reason')) {
                $table->dropColumn('delivery_failure_reason');
            }
        });
    }
};
