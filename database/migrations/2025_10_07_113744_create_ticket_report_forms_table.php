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
        Schema::create('ticket_report_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_visit_id')->unique()->constrained()->onDelete('cascade');
            
            // Step 1: Received by (JSON array of checklist option IDs)
            $table->json('received_by')->nullable();
            
            // Step 2: Job completion details
            $table->boolean('job_completed')->nullable();
            $table->boolean('instrument_working')->nullable();
            $table->string('mat_no')->nullable();
            $table->text('description')->nullable();
            $table->integer('quantity')->nullable();
            
            // Step 3: Alarm and action details
            $table->string('alarm_code')->nullable();
            $table->text('alarm_description')->nullable();
            $table->text('action')->nullable();
            $table->text('note')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_report_forms');
    }
};