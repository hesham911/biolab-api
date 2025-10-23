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
        // Add settings to engineers
        Schema::table('engineers', function (Blueprint $table) {
            $table->boolean('whatsapp_notifications')->default(true)
                ->comment('Whether to send WhatsApp notifications when signature added via engineer app');
            $table->boolean('enable_fingerprint')->default(true)
                ->comment('Whether fingerprint authentication is enabled for this engineer');
        });

        // Add availability to branchables pivot
        Schema::table('branchables', function (Blueprint $table) {
            $table->boolean('is_available')->default(true)
                ->comment('Whether the engineer is available for assignments in this branch');
        });

        // Set all existing engineer-branch relations to available
        DB::table('branchables')
            ->where('branchable_type', 'App\\Models\\Engineer')
            ->update(['is_available' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('engineers', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_notifications', 'enable_fingerprint']);
        });

        Schema::table('branchables', function (Blueprint $table) {
            $table->dropColumn('is_available');
        });
    }
};
