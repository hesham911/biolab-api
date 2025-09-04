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
        if (Schema::hasTable('users')){
            Schema::table('users',function (Blueprint $table){
                if (!Schema::hasColumn('users','type') &&
                    Schema::hasColumn('users','emails')
                ){
                    $table->string('type')->nullable()->after('emails');
                }

                if (!Schema::hasColumn('users','is_active') &&
                    Schema::hasColumn('users','emails')
                ){
                    $table->boolean('is_active')->default(true)->after('emails');
                }
            });

        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users')){
            Schema::table('users',function (Blueprint $table){
                if (Schema::hasColumn('users','is_active')){
                    $table->dropColumn('is_active');
                }
                if (Schema::hasColumn('users','type')){
                    $table->dropColumn('type');
                }
            });

        }
    }
};
