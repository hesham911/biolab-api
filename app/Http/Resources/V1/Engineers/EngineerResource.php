<?php

namespace App\Http\Resources\V1\Engineers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EngineerResource extends JsonResource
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
            'name' => $this->employee?->name,
            'email' => $this->employee?->email,
            'username' => $this->employee?->username,
            'is_active' => (bool) $this->employee?->is_active,
            'phones' => $this->whenLoaded('phones'),
            'branches' => $this->whenLoaded('branches'),
            'tickets' => $this->whenLoaded('tickets'),
            'image' => $this->getMedia('images')->map(function ($media) {
                $data = [
                    'id' => $media->id,
                    'name' => $media->name,
                    'file_name' => $media->file_name,
                    'mime_type' => $media->mime_type,
                    'size' => $media->size,
                    'url' => $media->getUrl(),
                ];

                // Add thumbnail URL for images
                if (str_starts_with($media->mime_type, 'image/')) {
                    $data['thumbnail_url'] = $media->getUrl('thumb');
                }

                return $data;
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
