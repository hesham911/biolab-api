<?php

namespace App\Http\Resources\V1\Branches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);
        $data['city_name'] = $this->city->name;
        $data['state_name'] = $this->state->name;

        return  $data;
    }
}
