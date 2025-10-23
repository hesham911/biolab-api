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
        Schema::table('ticket_report_signatures', function (Blueprint $table) {
            // Add source enum to track signature origin
            $table->enum('source', ['engineer_app', 'client_app'])->after('signed_at');
            
            // Add rating fields
            $table->unsignedTinyInteger('rating')->nullable()->after('source')
                ->comment('Service rating 1-5 stars');
            $table->text('rating_note')->nullable()->after('rating')
                ->comment('Optional note explaining the rating');
        });

        // Add check constraint for rating range after columns are created
        DB::statement('ALTER TABLE ticket_report_signatures ADD CONSTRAINT chk_rating_range CHECK (rating BETWEEN 1 AND 5)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop check constraint first
        DB::statement('ALTER TABLE ticket_report_signatures DROP CONSTRAINT IF EXISTS chk_rating_range');
        
        Schema::table('ticket_report_signatures', function (Blueprint $table) {
            // Drop columns
            $table->dropColumn(['source', 'rating', 'rating_note']);
        });
    }
};
