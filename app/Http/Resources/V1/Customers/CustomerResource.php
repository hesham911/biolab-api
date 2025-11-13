<?php

namespace App\Http\Resources\V1\Customers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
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
            'organization_id' => $this->organization_id,
            'is_active' => (bool) $this->employee?->is_active,
            'phones' => $this->whenLoaded('phones'),
            'branches' => $this->whenLoaded('branches'),
            'organization' => $this->whenLoaded('organization'),
            'products' => $this->whenLoaded('productSerials'),
        ];
    }
}
