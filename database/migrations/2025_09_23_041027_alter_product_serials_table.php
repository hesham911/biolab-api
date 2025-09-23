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
       if (Schema::hasTable('product_serials')){
           Schema::table('product_serials',function (Blueprint $table) {
               if (!Schema::hasColumn('product_serials','operating_date')
               && Schema::hasColumn('product_serials','status')
               ){
                   $table->date('operating_date')->after('status')->nullable();
               }

               if (!Schema::hasColumn('product_serials','organization_id')
                   && Schema::hasColumn('product_serials','product_id')
               ){
                   $table->foreignId('organization_id')
                       ->after('product_id')
                       ->nullable()
                       ->constrained('organizations')
                       ->references('id');
               }

               if (!Schema::hasColumn('product_serials','branch_id')
                   && Schema::hasColumn('product_serials','product_id')
               ){
                   $table->foreignId('branch_id')
                       ->after('product_id')
                       ->nullable()
                       ->constrained('branches')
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
        if (Schema::hasTable('product_serials')){
            if (Schema::hasColumn('product_serials','operating_date')){
                Schema::table('product_serials',function (Blueprint $table) {
                    $table->dropColumn('operating_date');
                });
            }

            if (Schema::hasColumn('product_serials','branch_id')){
                Schema::table('product_serials',function (Blueprint $table) {
                    $table->dropColumn('branch_id');
                });
            }

            if (Schema::hasColumn('product_serials','organization_id')){
                Schema::table('product_serials',function (Blueprint $table) {
                    $table->dropColumn('organization_id');
                });
            }
        }
    }
};
