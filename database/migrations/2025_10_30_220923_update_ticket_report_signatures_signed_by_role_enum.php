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
        // Step 1: Update all existing 'instrument_user' values to 'customer'
        DB::table('ticket_report_signatures')
            ->where('signed_by_role', 'instrument_user')
            ->update(['signed_by_role' => 'customer']);

        // Step 2: Modify the enum column to change 'instrument_user' to 'customer'
        // MySQL doesn't support direct enum modification, so we need to:
        // 1. Add a temporary column with new enum values
        // 2. Copy data
        // 3. Drop old column
        // 4. Rename new column
        
        DB::statement("
            ALTER TABLE ticket_report_signatures
            MODIFY COLUMN signed_by_role ENUM('engineer', 'customer') NOT NULL
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Step 1: Update all existing 'customer' values back to 'instrument_user'
        DB::table('ticket_report_signatures')
            ->where('signed_by_role', 'customer')
            ->update(['signed_by_role' => 'instrument_user']);

        // Step 2: Revert enum column back to original
        DB::statement("
            ALTER TABLE ticket_report_signatures
            MODIFY COLUMN signed_by_role ENUM('engineer', 'instrument_user') NOT NULL
        ");
    }
};
