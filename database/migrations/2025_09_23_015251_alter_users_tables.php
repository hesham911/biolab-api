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
            if (!Schema::hasColumn('users','username'))
            {
                Schema::table('users', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }

        if (Schema::hasTable('customers')){
            if (!Schema::hasColumn('customers','username'))
            {
                Schema::table('customers', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }

        if (Schema::hasTable('engineers')){
            if (!Schema::hasColumn('engineers','username'))
            {
                Schema::table('engineers', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }

        if (Schema::hasTable('sellers')){
            if (!Schema::hasColumn('sellers','username'))
            {
                Schema::table('sellers', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }

        if (Schema::hasTable('stockers')){
            if (!Schema::hasColumn('stockers','username'))
            {
                Schema::table('stockers', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }

        if (Schema::hasTable('exhibitions')){
            if (!Schema::hasColumn('exhibitions','username'))
            {
                Schema::table('exhibitions', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }

        if (Schema::hasTable('deliveries')){
            if (!Schema::hasColumn('deliveries','username'))
            {
                Schema::table('deliveries', function (Blueprint $table){
                    $table->string('username')->nullable()->unique()->after('id');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users')){
            if (Schema::hasColumn('users','username'))
            {
                Schema::table('users', function (Blueprint $table){
                    $table->dropColumn('username');
                });
            }
        }

        if (Schema::hasTable('customers')){
            if (Schema::hasColumn('customers','username'))
            {
                Schema::table('customers', function (Blueprint $table){
                    $table->dropColumn('username');
                });
            }
        }

        if (Schema::hasTable('engineers')){
            if (Schema::hasColumn('engineers','username'))
            {
                Schema::table('engineers', function (Blueprint $table){
                    $table->dropColumn('username');
                });
            }
        }

        if (Schema::hasTable('sellers')){
            if (Schema::hasColumn('sellers','username'))
            {
                Schema::table('sellers', function (Blueprint $table){
                    $table->dropColumn('username');
                });
            }
        }

        if (Schema::hasTable('stockers')){
            if (Schema::hasColumn('stockers','username'))
            {
                Schema::table('stockers', function (Blueprint $table){
                    $table->dropColumn('username');
                });
            }
        }

        if (Schema::hasTable('exhibitions')){
            if (Schema::hasColumn('exhibitions','username'))
            {
                Schema::table('exhibitions', function (Blueprint $table){
                    $table->dropColumn('username');
                });
            }
        }

        if (Schema::hasTable('deliveries')){
            if (Schema::hasColumn('deliveries','username'))
            {
                Schema::table('deliveries', function (Blueprint $table){
                    $table->string('username')->unique()->after('id');
                });
            }
        }
    }
};
