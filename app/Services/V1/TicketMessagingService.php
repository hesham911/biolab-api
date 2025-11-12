<?php

namespace App\Services\V1;

use App\Events\TicketMessageCreated;
use App\Models\Ticket;
use App\Models\TicketConversation;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketMessagingService
{
    /**
     * Create a new message for a ticket
     */
    public function createMessage(
        Ticket $ticket,
        $user,
        string $message,
        array $attachments = []
    ): TicketMessage {
        return DB::transaction(function () use ($ticket, $user, $message, $attachments) {
            // Get or create an open conversation
            $conversation = $this->getOrCreateOpenConversation($ticket, $user);

            // Create message
            $ticketMessage = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'ticket_conversation_id' => $conversation->id,
                'sender_type' => get_class($user),
                'sender_id' => $user->id,
                'message' => $message,
                'created_at' => now(),
            ]);

            // Attach files if provided
            if (!empty($attachments)) {
                foreach ($attachments as $file) {
                    $ticketMessage->addMedia($file)
                        ->toMediaCollection('attachments');
                }
            }

            // Reload message with relationships for broadcasting
            $ticketMessage = $ticketMessage->fresh(['sender', 'conversation']);

            // Broadcast message created event
            event(new TicketMessageCreated($ticketMessage));

            return $ticketMessage;
        });
    }

    /**
     * Get or create an open conversation for the ticket
     */
    private function getOrCreateOpenConversation(Ticket $ticket, $user): TicketConversation
    {
        // Try to get the latest open conversation
        $conversation = $ticket->conversations()
            ->whereNull('closed_at')
            ->latest('created_at')
            ->first();

        // If no open conversation exists, create one
        if (!$conversation) {
            $conversation = TicketConversation::create([
                'ticket_id' => $ticket->id,
                'opened_by_type' => get_class($user),
                'opened_by_id' => $user->id,
                'reason' => 'New message conversation',
                'created_at' => now(),
            ]);
        }

        return $conversation;
    }

}
