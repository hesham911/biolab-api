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
        Schema::create('legacy_user_ids', function (Blueprint $table) {
            $table->id();
            $table->integer('legacy_usr_id')->unique();
            $table->string('legacy_job_type');
            $table->morphs('userable');  // userable_type, userable_id for polymorphic relation
            $table->string('old_username');
            $table->string('old_branch')->nullable();
            $table->timestamps();

            $table->index('legacy_job_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('legacy_user_ids');
    }
};
