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
        Schema::create('username_changes', function (Blueprint $table) {
            $table->id();
            $table->integer('legacy_cstm_id');
            $table->string('old_username');
            $table->string('new_username');
            $table->string('old_cstm_name');
            $table->string('old_cstm_phone')->nullable();
            $table->string('old_cstm_phone2')->nullable();
            $table->string('old_cstm_phone3')->nullable();
            $table->string('new_email');
            $table->boolean('contacted')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('legacy_cstm_id');
            $table->index('contacted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('username_changes');
    }
};
