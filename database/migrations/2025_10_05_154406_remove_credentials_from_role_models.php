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
        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn([
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                    'password'
                ]);
            });
        }

        if (Schema::hasTable('engineers')) {
            Schema::table('engineers', function (Blueprint $table) {
                $table->dropColumn([
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                    'password'
                ]);
            });
        }

        if (Schema::hasTable('sellers')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->dropColumn([
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                    'password'
                ]);
            });
        }

        if (Schema::hasTable('stockers')) {
            Schema::table('stockers', function (Blueprint $table) {
                $table->dropColumn([
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                    'password'
                ]);
            });
        }

        if (Schema::hasTable('deliveries')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->dropColumn([
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                    'password'
                ]);
            });
        }

        if (Schema::hasTable('exhibitions')) {
            Schema::table('exhibitions', function (Blueprint $table) {
                $table->dropColumn([
                    'name',
                    'username',
                    'email',
                    'email_verified_at',
                    'password'
                ]);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Add columns back if needed
        if (Schema::hasTable('customers')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
            });
        }

        if (Schema::hasTable('engineers')) {
            Schema::table('engineers', function (Blueprint $table) {
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
            });
        }

        if (Schema::hasTable('sellers')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
            });
        }

        if (Schema::hasTable('stockers')) {
            Schema::table('stockers', function (Blueprint $table) {
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
            });
        }

        if (Schema::hasTable('deliveries')) {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
            });
        }

        if (Schema::hasTable('exhibitions')) {
            Schema::table('exhibitions', function (Blueprint $table) {
                $table->string('name');
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
            });
        }
    }
};
