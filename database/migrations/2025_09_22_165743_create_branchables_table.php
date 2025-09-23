<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('branchables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')
                ->constrained();
            $table->morphs('branchable');
            $table->foreignId('assigned_by')->nullable()->index();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'branchable_type', 'branchable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branchables');
    }
};
