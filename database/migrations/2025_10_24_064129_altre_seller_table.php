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
        if (Schema::hasTable('sellers')){
            Schema::table('sellers',function (Blueprint $table){
               if (
                   !Schema::hasColumn('sellers','current_branch_id')
                   && Schema::hasColumn('sellers','is_active')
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
        if (Schema::hasTable('sellers')){
            if (Schema::hasColumn('sellers','current_branch_id')){
                Schema::table('sellers', function (Blueprint $table) {
                    $table->dropForeign(['current_branch_id']);
                    $table->dropColumn('current_branch_id');
                });
            }
        }

    }
};
