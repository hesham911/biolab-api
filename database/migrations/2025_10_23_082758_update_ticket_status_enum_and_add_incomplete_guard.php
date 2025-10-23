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
        // First drop the old enum constraint
        DB::statement("ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_status_check");

        // Update enum values
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (
            status IN ('requested', 'assign', 'reject', 'accept', 'transfer', 'need_signature', 'complete', 'incomplete')
        )");

        // Add generated column for incomplete guard
        Schema::table('tickets', function (Blueprint $table) {
            // Add the generated column that will be NULL unless status is incomplete
            $table->unsignedBigInteger('incomplete_serial_key')
                ->virtualAs("CASE WHEN status = 'incomplete' THEN product_serial_id ELSE NULL END")
                ->nullable();

            // Add unique index to prevent multiple incomplete tickets for same serial
            $table->unique('incomplete_serial_key', 'uix_tickets_incomplete_serial');
        });

        // Migrate existing statuses
        DB::table('tickets')->where('status', 'queued')->orWhere('status', 'assigned')
            ->update(['status' => 'assign']);
        
        DB::table('tickets')->where('status', 'accepted')->orWhere('status', 'in_visit')
            ->update(['status' => 'accept']);
        
        DB::table('tickets')->where('status', 'awaiting_spares')->orWhere('status', 'revisit_required')
            ->update(['status' => 'incomplete']);
        
        DB::table('tickets')->where('status', 'completed')
            ->update(['status' => 'complete']);
        
        // Handle cancelled tickets - mark as archived and incomplete
        DB::table('tickets')->where('status', 'cancelled')
            ->update([
                'status' => 'incomplete',
                'archived_at' => now()
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove the incomplete guard
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropUnique('uix_tickets_incomplete_serial');
            $table->dropColumn('incomplete_serial_key');
        });

        // Restore original enum constraint
        DB::statement("ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_status_check");
        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (
            status IN ('requested', 'queued', 'assigned', 'accepted', 'rejected', 'in_visit', 
                      'awaiting_spares', 'revisit_required', 'completed', 'cancelled')
        )");

        // Note: We don't revert the status changes as it would be complex to determine original states
    }
};
