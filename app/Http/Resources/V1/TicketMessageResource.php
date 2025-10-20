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
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticket_id,
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name ?? $this->user->employee?->user->name ?? 'Unknown',
            ],
            'sender_role' => $this->sender_role,
            'message' => $this->message,
            'attachments' => $this->getAttachmentUrls(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}

