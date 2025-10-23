<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ticket_timeline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->onDelete('cascade');
            $table->string('status_from');
            $table->string('status_to');
            $table->nullableMorphs('action_by');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
            
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('ticket_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['reject', 'transfer']);
            $table->text('reason');
            $table->foreignId('created_by')->constrained('users')->onDelete('cascade');
            $table->timestamp('created_at')->useCurrent();
            
            $table->index(['ticket_id', 'type', 'created_at']);
        });

        // Migrate existing reject reasons from tickets table
        DB::table('tickets')
            ->whereNotNull('reject_reason')
            ->orderBy('rejected_at')
            ->chunk(100, function ($tickets) {
                foreach ($tickets as $ticket) {
                    DB::table('ticket_actions')->insert([
                        'ticket_id' => $ticket->id,
                        'type' => 'reject',
                        'reason' => $ticket->reject_reason,
                        'created_by' => $ticket->assigned_engineer_id ?? 1, // fallback to admin
                        'created_at' => $ticket->rejected_at ?? $ticket->updated_at
                    ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_actions');
        Schema::dropIfExists('ticket_timeline');
    }
};
