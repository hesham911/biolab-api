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
        // Drop triggers
        DB::statement("DROP TRIGGER IF EXISTS trg_tickets_incomplete_key_insert");
        DB::statement("DROP TRIGGER IF EXISTS trg_tickets_incomplete_key_update");

        // Remove the unique index
        try {
            DB::statement("ALTER TABLE tickets DROP INDEX uix_tickets_incomplete_serial");
        } catch (\Exception $e) {
            // Index might not exist, continue
        }

        // Remove the column
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('incomplete_serial_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Re-add the column
        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('incomplete_serial_key')->nullable()->after('product_serial_id');
        });

        // Re-create triggers
        DB::statement("
            CREATE TRIGGER trg_tickets_incomplete_key_insert
            BEFORE INSERT ON tickets
            FOR EACH ROW
            SET NEW.incomplete_serial_key = IF(NEW.status = 'incomplete', NEW.product_serial_id, NULL)
        ");

        DB::statement("
            CREATE TRIGGER trg_tickets_incomplete_key_update
            BEFORE UPDATE ON tickets
            FOR EACH ROW
            SET NEW.incomplete_serial_key = IF(NEW.status = 'incomplete', NEW.product_serial_id, NULL)
        ");

        // Update existing rows
        DB::statement("
            UPDATE tickets 
            SET incomplete_serial_key = IF(status = 'incomplete', product_serial_id, NULL)
        ");

        // Re-create unique index
        DB::statement("
            CREATE UNIQUE INDEX uix_tickets_incomplete_serial 
            ON tickets (incomplete_serial_key)
        ");
    }
};
