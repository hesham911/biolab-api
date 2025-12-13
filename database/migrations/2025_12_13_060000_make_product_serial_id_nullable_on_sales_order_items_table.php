<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Drop the foreign key so we can alter the column
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropForeign(['product_serial_id']);
        });

        // Make the column nullable using raw SQL to avoid requiring doctrine/dbal
        DB::statement('ALTER TABLE sales_order_items MODIFY product_serial_id BIGINT UNSIGNED NULL');

        // Recreate the foreign key with nullOnDelete
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->foreign('product_serial_id')
                ->references('id')
                ->on('product_serials')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop the foreign key so we can alter the column
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropForeign(['product_serial_id']);
        });

        // Make the column NOT NULL again
        DB::statement('ALTER TABLE sales_order_items MODIFY product_serial_id BIGINT UNSIGNED NOT NULL');

        // Recreate the original foreign key (cascade not needed here, keep simple)
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->foreign('product_serial_id')
                ->references('id')
                ->on('product_serials');
        });
    }
};
