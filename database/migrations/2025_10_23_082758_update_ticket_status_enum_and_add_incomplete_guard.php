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
        // Migrate existing statuses BEFORE changing the enum
        DB::table('tickets')
            ->whereIn('status', ['queued', 'assigned'])
            ->update(['status' => 'requested']); // Temporarily use requested
        
        DB::table('tickets')
            ->whereIn('status', ['accepted', 'in_visit'])
            ->update(['status' => 'requested']); // Temporarily use requested
        
        DB::table('tickets')
            ->whereIn('status', ['awaiting_spares', 'revisit_required'])
            ->update(['status' => 'requested']); // Temporarily use requested
        
        DB::table('tickets')
            ->where('status', 'completed')
            ->update(['status' => 'requested']); // Temporarily use requested
        
        DB::table('tickets')
            ->where('status', 'cancelled')
            ->update(['status' => 'requested']); // Temporarily use requested

        // Now modify the ENUM column to include new values
        DB::statement("ALTER TABLE tickets MODIFY COLUMN status ENUM(
            'requested', 'assign', 'reject', 'accept', 'transfer', 
            'need_signature', 'complete', 'incomplete'
        ) NOT NULL DEFAULT 'requested'");

        // Now update to final statuses
        DB::statement("UPDATE tickets SET status = 'assign' WHERE status = 'requested' AND (assigned_at IS NOT NULL OR assigned_engineer_id IS NOT NULL)");
        DB::statement("UPDATE tickets SET status = 'accept' WHERE accepted_at IS NOT NULL");
        DB::statement("UPDATE tickets SET status = 'incomplete' WHERE report_submitted_at IS NOT NULL AND completed_at IS NULL");
        DB::statement("UPDATE tickets SET status = 'complete' WHERE completed_at IS NOT NULL");
        DB::statement("UPDATE tickets SET status = 'incomplete', archived_at = NOW() WHERE archived_at IS NOT NULL");

        // Add generated column for incomplete guard using raw SQL
        // Note: We use a simple nullable column instead of generated to avoid foreign key issues
        DB::statement("
            ALTER TABLE tickets 
            ADD COLUMN incomplete_serial_key BIGINT UNSIGNED NULL
        ");

        // Create trigger to maintain the incomplete_serial_key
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

        // Add unique index to prevent multiple incomplete tickets for same serial
        DB::statement("
            CREATE UNIQUE INDEX uix_tickets_incomplete_serial 
            ON tickets (incomplete_serial_key)
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop triggers
        DB::statement("DROP TRIGGER IF EXISTS trg_tickets_incomplete_key_insert");
        DB::statement("DROP TRIGGER IF EXISTS trg_tickets_incomplete_key_update");

        // Remove the incomplete guard
        DB::statement("DROP INDEX uix_tickets_incomplete_serial ON tickets");
        
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('incomplete_serial_key');
        });

        // Restore original enum values (best effort - data may be inconsistent)
        DB::statement("ALTER TABLE tickets MODIFY COLUMN status ENUM(
            'requested', 'queued', 'assigned', 'accepted', 'rejected', 'in_visit', 
            'awaiting_spares', 'revisit_required', 'completed', 'cancelled'
        ) NOT NULL DEFAULT 'requested'");

        // Note: We don't revert the status changes as it would be complex to determine original states
        // Any new status values will be set to 'requested' by MySQL
    }
};
