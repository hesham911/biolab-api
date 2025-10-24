<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deliveries')){
            Schema::table('deliveries',function (Blueprint $table){
                if (
                    !Schema::hasColumn('deliveries','current_branch_id')
                    && Schema::hasColumn('deliveries','is_active')
                ){
                    $table->foreignId('current_branch_id')
                        ->after('is_active')
                        ->nullable()
                        ->constrained('branches')
                        ->onDelete('set null')
                        ->references('id');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('deliveries')){
            if (Schema::hasColumn('deliveries','current_branch_id')){
                Schema::table('deliveries', function (Blueprint $table) {
                    $table->dropForeign(['current_branch_id']);
                    $table->dropColumn('current_branch_id');
                });
            }
        }

    }
};
