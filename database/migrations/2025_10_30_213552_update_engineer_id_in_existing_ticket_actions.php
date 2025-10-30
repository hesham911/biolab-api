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
        // Update engineer_id for existing transfer actions using visits
        DB::table('ticket_actions')
            ->where('type', 'transfer')
            ->whereNull('engineer_id')
            ->update([
                'engineer_id' => DB::raw('(
                    SELECT tv.engineer_id 
                    FROM ticket_visits tv 
                    WHERE tv.ticket_id = ticket_actions.ticket_id 
                    AND tv.is_transfer = 1 
                    ORDER BY tv.created_at DESC 
                    LIMIT 1
                )')
            ]);

        // Update engineer_id for existing reject actions
        // Try to find engineer from visits that ended before or at reject time
        DB::statement("
            UPDATE ticket_actions ta
            SET engineer_id = (
                SELECT tv.engineer_id 
                FROM ticket_visits tv 
                WHERE tv.ticket_id = ta.ticket_id 
                AND tv.ended_at IS NOT NULL
                AND tv.ended_at <= ta.created_at
                AND tv.is_transfer = 0
                ORDER BY tv.ended_at DESC 
                LIMIT 1
            )
            WHERE ta.type = 'reject' 
            AND ta.engineer_id IS NULL
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration updates existing data, no need to reverse
    }
};
