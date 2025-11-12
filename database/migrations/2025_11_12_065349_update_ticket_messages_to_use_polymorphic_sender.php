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
        // Add new polymorphic columns
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->string('sender_type')->nullable()->after('ticket_conversation_id');
            $table->unsignedBigInteger('sender_id')->nullable()->after('sender_type');
            $table->index(['sender_type', 'sender_id']);
        });

        // Migrate existing data
        // Get all existing messages
        $messages = DB::table('ticket_messages')->get();
        
        foreach ($messages as $message) {
            $senderType = null;
            $senderId = null;

            // Determine sender_type based on sender_role
            if ($message->sender_role === 'admin') {
                $senderType = 'App\\Models\\User';
                $senderId = $message->user_id;
            } elseif (in_array($message->sender_role, ['engineer', 'customer'])) {
                $senderType = 'App\\Models\\Employee';
                $senderId = $message->user_id;
            }

            // Update the record
            if ($senderType && $senderId) {
                DB::table('ticket_messages')
                    ->where('id', $message->id)
                    ->update([
                        'sender_type' => $senderType,
                        'sender_id' => $senderId,
                    ]);
            }
        }

        // Now make the columns non-nullable and drop old columns
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->string('sender_type')->nullable(false)->change();
            $table->unsignedBigInteger('sender_id')->nullable(false)->change();
            
            // Drop old columns
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'sender_role', 'attachments']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Add back old columns
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->foreignId('user_id')->after('ticket_conversation_id')->constrained()->onDelete('cascade');
            $table->string('sender_role')->after('user_id');
            $table->json('attachments')->nullable()->after('message');
        });

        // Migrate data back
        $messages = DB::table('ticket_messages')->get();
        
        foreach ($messages as $message) {
            $userId = $message->sender_id;
            $senderRole = 'user';

            if ($message->sender_type === 'App\\Models\\User') {
                $senderRole = 'admin';
            } elseif ($message->sender_type === 'App\\Models\\Employee') {
                // You might need to determine if engineer or customer
                // For simplicity, defaulting to 'engineer'
                $senderRole = 'engineer';
            }

            DB::table('ticket_messages')
                ->where('id', $message->id)
                ->update([
                    'user_id' => $userId,
                    'sender_role' => $senderRole,
                ]);
        }

        // Drop polymorphic columns
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropIndex(['sender_type', 'sender_id']);
            $table->dropColumn(['sender_type', 'sender_id']);
        });
    }
};
