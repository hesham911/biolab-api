<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->index(['organization_id', 'city_id', 'is_active'], 'branches_org_city_active_idx');
            $table->index(['organization_id', 'state_id', 'is_active'], 'branches_org_state_active_idx');
        });

        Schema::table('tickets', function (Blueprint $table) {
            // Helpful for active load subquery filters
            $table->index(['assigned_branch_id', 'status'], 'tickets_assigned_branch_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropIndex('branches_org_city_active_idx');
            $table->dropIndex('branches_org_state_active_idx');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_assigned_branch_status_idx');
        });
    }
};


