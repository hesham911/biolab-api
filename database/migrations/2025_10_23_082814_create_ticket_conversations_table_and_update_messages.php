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
        // Create conversations table
        Schema::create('ticket_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->onDelete('cascade');
            $table->nullableMorphs('opened_by');
            $table->text('reason')->comment('Required reason for opening the conversation');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            
            $table->index(['ticket_id', 'created_at']);
        });

        // Add conversation_id to messages
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->foreignId('ticket_conversation_id')->after('ticket_id')
                ->constrained('ticket_conversations')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropForeign(['ticket_conversation_id']);
            $table->dropColumn('ticket_conversation_id');
        });

        Schema::dropIfExists('ticket_conversations');
    }
};
