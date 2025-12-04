<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ticket_report_forms', function (Blueprint $table) {
            // Convert boolean to tinyInteger (0, 1, 2)
            // 0 = not working, 1 = working, 2 = under test
            // First, convert existing boolean values to integer
            DB::statement('ALTER TABLE ticket_report_forms MODIFY COLUMN instrument_working TINYINT NULL');
            
            // Update existing data: true -> 1, false -> 0, null -> null
            DB::statement('UPDATE ticket_report_forms SET instrument_working = CASE 
                WHEN instrument_working = 1 THEN 1 
                WHEN instrument_working = 0 THEN 0 
                ELSE NULL 
            END');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ticket_report_forms', function (Blueprint $table) {
            // Convert back to boolean
            // 0 -> false, 1 -> true, 2 -> true (default to working), null -> null
            DB::statement('UPDATE ticket_report_forms SET instrument_working = CASE 
                WHEN instrument_working = 0 THEN 0 
                WHEN instrument_working IN (1, 2) THEN 1 
                ELSE NULL 
            END');
            
            DB::statement('ALTER TABLE ticket_report_forms MODIFY COLUMN instrument_working BOOLEAN NULL');
        });
    }
};
