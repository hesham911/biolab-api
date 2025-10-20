<?php

namespace App\Services\V1;

use App\Events\TicketMessageCreated;
use App\Models\Ticket;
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
        User $user,
        string $message,
        array $attachments = []
    ): TicketMessage {
        return DB::transaction(function () use ($ticket, $user, $message, $attachments) {
            // Determine sender role
            $senderRole = $this->determineSenderRole($user);

            // Create message
            $ticketMessage = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => $user->id,
                'sender_role' => $senderRole,
                'message' => $message,
            ]);

            // Attach files if provided
            if (!empty($attachments)) {
                foreach ($attachments as $file) {
                    $ticketMessage->addMedia($file)
                        ->toMediaCollection('attachments');
                }
            }

            // Broadcast message created event
            event(new TicketMessageCreated($ticketMessage));

            return $ticketMessage->fresh();
        });
    }

    /**
     * Determine sender role based on user
     */
    private function determineSenderRole(User $user): string
    {
        // Check if User model (admin/dashboard user)
        if ($user instanceof \App\Models\User) {
            return 'admin';
        }

        // Check if Employee model
        if ($user instanceof \App\Models\Employee) {
            if ($user->isEngineer()) {
                return 'engineer';
            }
            if ($user->isCustomer()) {
                return 'customer';
            }
        }

        return 'user';
    }
}

