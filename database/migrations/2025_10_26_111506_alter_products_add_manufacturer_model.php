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
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'manufacturer')) {
                $table->string('manufacturer', 191)->nullable()->after('name_ar');
            }
            if (!Schema::hasColumn('products', 'model')) {
                $table->string('model', 191)->nullable()->after('manufacturer');
            }
        });

        // Add composite unique index for deduplication
        if (!Schema::hasColumn('products', 'manufacturer') || !Schema::hasColumn('products', 'model')) {
            Schema::table('products', function (Blueprint $table) {
                // Drop index if exists (for idempotency)
                try {
                    $table->dropUnique(['manufacturer', 'model', 'name_en']);
                } catch (\Exception $e) {
                    // Index doesn't exist, continue
                }
                
                $table->unique(['manufacturer', 'model', 'name_en'], 'products_unique_key');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_unique_key');
            $table->dropColumn(['manufacturer', 'model']);
        });
    }
};
