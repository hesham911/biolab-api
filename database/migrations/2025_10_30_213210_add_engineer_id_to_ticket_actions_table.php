<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ticket_actions', function (Blueprint $table) {
            $table->foreignId('engineer_id')->nullable()->after('created_by')->constrained('engineers')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ticket_actions', function (Blueprint $table) {
            $table->dropForeign(['engineer_id']);
            $table->dropColumn('engineer_id');
        });
    }
};
