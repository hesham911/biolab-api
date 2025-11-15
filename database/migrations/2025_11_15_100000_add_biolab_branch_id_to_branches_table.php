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
        Schema::table('branches', function (Blueprint $table) {
            $table->unsignedBigInteger('biolab_branch_id')->nullable()->after('organization_id');
            $table->foreign('biolab_branch_id')
                ->references('id')
                ->on('branches')
                ->onDelete('set null');
            $table->index('biolab_branch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropForeign(['biolab_branch_id']);
            $table->dropIndex(['biolab_branch_id']);
            $table->dropColumn('biolab_branch_id');
        });
    }
};


