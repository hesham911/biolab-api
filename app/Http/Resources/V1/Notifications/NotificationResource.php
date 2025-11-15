<?php

namespace App\Http\Resources\V1\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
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
            // Useful for debugging which user owns this notification
            'notifiable_id' => $this->notifiable_id,
            'notifiable_type' => $this->notifiable_type,
            'type' => $this->data['type'] ?? null,
            'entity' => $this->data['entity'] ?? null,
            'entity_id' => $this->data['entity_id'] ?? null,
            'title' => $this->data['title'] ?? '',
            'body' => $this->data['body'] ?? '',
            'route' => $this->data['route'] ?? null,
            'event_type' => $this->data['event_type'] ?? null,
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

