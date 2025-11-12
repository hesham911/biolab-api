<?php

namespace App\Events;

use App\Models\TicketMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketMessageCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public TicketMessage $message
    ) {
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("ticket.{$this->message->ticket_id}"),
        ];
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        $sender = $this->message->sender;
        
        return [
            'message_id' => $this->message->id,
            'ticket_id' => $this->message->ticket_id,
            'conversation_id' => $this->message->ticket_conversation_id,
            'sender' => [
                'id' => $sender?->id,
                'name' => $this->getSenderName($sender),
                'type' => $this->getSenderRole(),
            ],
            'message' => $this->message->message,
            'attachments' => $this->message->getAttachmentUrls(),
            'created_at' => $this->message->created_at?->toISOString(),
        ];
    }

    /**
     * Get sender role based on sender type
     */
    private function getSenderRole(): string
    {
        if ($this->message->sender_type === 'App\Models\User') {
            return 'admin';
        }
        
        if ($this->message->sender_type === 'App\Models\Employee') {
            $sender = $this->message->sender;
            if ($sender && method_exists($sender, 'isEngineer') && $sender->isEngineer()) {
                return 'engineer';
            }
            if ($sender && method_exists($sender, 'isCustomer') && $sender->isCustomer()) {
                return 'customer';
            }
        }
        
        return 'user';
    }

    /**
     * Get sender name
     */
    private function getSenderName($sender): string
    {
        if (!$sender) {
            return 'Unknown';
        }

        // If User model
        if ($sender instanceof \App\Models\User) {
            return $sender->name ?? 'Unknown';
        }

        // If Employee model
        if ($sender instanceof \App\Models\Employee) {
            return $sender->name ?? 'Unknown';
        }

        return 'Unknown';
    }
}

