<?php

namespace App\Http\Resources\V1\Exhibitions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExhibitionResource extends JsonResource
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
