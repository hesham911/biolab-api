<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove the legacy single-material scalar columns. Canonical spare-part
     * data now lives exclusively in `materials_used` (JSON). Meaningful
     * non-material narrative previously held in `description` is preserved in
     * `work_summary` by the `materials:rederive` command, which MUST be run
     * before this migration on any environment carrying legacy data.
     */
    public function up(): void
    {
        Schema::table('ticket_report_forms', function (Blueprint $table) {
            $table->dropColumn(['mat_no', 'quantity', 'description']);
        });
    }

    public function down(): void
    {
        Schema::table('ticket_report_forms', function (Blueprint $table) {
            $table->string('mat_no')->nullable()->after('instrument_working');
            $table->text('description')->nullable()->after('mat_no');
            $table->integer('quantity')->nullable()->after('description');
        });
    }
};
