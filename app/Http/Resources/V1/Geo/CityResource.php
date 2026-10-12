<?php

namespace App\Http\Resources\V1\Geo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CityResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     country_id: int,
     *     state_id: int,
     *     country_code: string|null,
     *     country_name: string,
     *     state_name: string
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'country_id' => $this->country_id,
            'state_id' => $this->state_id,
            'country_code' => $this->country_code,
            'country_name' => $this->whenLoaded('country', fn () => $this->country?->name ?? '', ''),
            'state_name' => $this->whenLoaded('state', fn () => $this->state?->name ?? '', ''),
        ];
    }
}
