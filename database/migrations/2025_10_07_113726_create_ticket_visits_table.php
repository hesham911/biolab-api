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
        Schema::create('ticket_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->onDelete('cascade');
            $table->unsignedSmallInteger('visit_no')->default(1);
            $table->foreignId('engineer_id')->constrained()->onDelete('cascade');
            $table->enum('source', ['client_request', 'periodic']);
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->boolean('is_final')->default(false);
            $table->timestamps();
            
            // Indexes
            $table->index(['ticket_id', 'visit_no']);
            $table->index(['engineer_id', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_visits');
    }
};