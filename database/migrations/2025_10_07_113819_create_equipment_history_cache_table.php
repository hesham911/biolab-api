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
        Schema::create('equipment_history_cache', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_serial_id')->unique()->constrained()->onDelete('cascade');
            $table->foreignId('last_ticket_id')->nullable()->constrained('tickets')->onDelete('set null');
            $table->enum('last_status', [
                'requested', 'queued', 'assigned', 'accepted', 'rejected', 
                'in_visit', 'awaiting_spares', 'revisit_required', 'completed', 'cancelled'
            ])->nullable();
            $table->timestamp('last_completed_at')->nullable();
            $table->integer('total_visits')->default(0);
            $table->integer('mttr_minutes')->nullable(); // Mean Time To Repair
            $table->integer('mtbf_days')->nullable(); // Mean Time Between Failures
            $table->timestamps();
            
            $table->index(['product_serial_id', 'last_completed_at'], 'eq_history_serial_completed_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipment_history_cache');
    }
};