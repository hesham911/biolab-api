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
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->foreignId('product_serial_id')->nullable()->constrained()->onDelete('set null');
            $table->enum('type', ['client_request', 'periodic']);
            $table->enum('status', [
                'requested', 'queued', 'assigned', 'accepted', 'rejected', 
                'in_visit', 'awaiting_spares', 'revisit_required', 'completed', 'cancelled'
            ])->default('requested');
            $table->enum('priority', ['normal', 'urgent'])->default('normal');
            
            // Timestamps for timing analysis
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('visit_started_at')->nullable();
            $table->timestamp('report_submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('transferred_at')->nullable();
            
            $table->foreignId('assigned_branch_id')->nullable()->constrained('branches')->onDelete('set null');
            $table->foreignId('assigned_engineer_id')->nullable()->constrained('engineers')->onDelete('set null');
            
            $table->text('reject_reason')->nullable();
            $table->text('notes')->nullable();
            
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['status', 'assigned_branch_id']);
            $table->index(['assigned_engineer_id', 'status']);
            $table->index(['customer_id', 'status']);
            $table->index(['product_serial_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};