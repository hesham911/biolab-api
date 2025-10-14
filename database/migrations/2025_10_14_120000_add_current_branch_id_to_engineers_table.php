<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('engineers', function (Blueprint $table) {
            $table->foreignId('current_branch_id')
                ->nullable()
                ->after('is_active')
                ->constrained('branches')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('engineers', function (Blueprint $table) {
            $table->dropForeign(['current_branch_id']);
            $table->dropColumn('current_branch_id');
        });
    }
};

