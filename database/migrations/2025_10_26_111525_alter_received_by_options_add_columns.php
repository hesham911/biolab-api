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
        if (Schema::hasTable('received_by_options')) {
            Schema::table('received_by_options', function (Blueprint $table) {
                if (!Schema::hasColumn('received_by_options', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('options_ar');
                }
                if (!Schema::hasColumn('received_by_options', 'sort')) {
                    $table->smallInteger('sort')->default(0)->after('is_active');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('received_by_options')) {
            Schema::table('received_by_options', function (Blueprint $table) {
                $table->dropColumn(['is_active', 'sort']);
            });
        }
    }
};
