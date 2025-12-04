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
        if (Schema::hasTable('branch_customer') && !Schema::hasColumn('branch_customer', 'assigned_by')) {
            Schema::table('branch_customer', function (Blueprint $table) {
                $table->foreignId('assigned_by')->nullable()->after('customer_id')->constrained('users')->nullOnDelete();
                $table->timestamp('assigned_at')->nullable()->after('assigned_by');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('branch_customer') && Schema::hasColumn('branch_customer', 'assigned_by')) {
            Schema::table('branch_customer', function (Blueprint $table) {
                $table->dropForeign(['assigned_by']);
                $table->dropColumn(['assigned_by', 'assigned_at']);
            });
        }
    }
};
