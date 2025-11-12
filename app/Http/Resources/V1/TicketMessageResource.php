<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketMessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sender = $this->sender;
        $senderRole = $this->getSenderRole();
        
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'conversation_id' => $this->ticket_conversation_id,
            'sender' => [
                'id' => $sender?->id,
                'name' => $this->getSenderName($sender),
                'type' => $senderRole,
            ],
            'message' => $this->message,
            'attachments' => $this->getAttachmentUrls(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * Get sender role based on sender type
     */
    private function getSenderRole(): string
    {
        if ($this->sender_type === 'App\Models\User') {
            return 'admin';
        }
        
        if ($this->sender_type === 'App\Models\Employee') {
            $sender = $this->sender;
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

