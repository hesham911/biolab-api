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
        
        // Safely access city and state names
        $data['city_name'] = $this->city?->name ?? '';
        $data['state_name'] = $this->state?->name ?? '';

        // Provide a generic 'name' key for frontend selects
        $locale = app()->getLocale();
        $preferred = $locale === 'ar' ? ($this->name_ar ?: $this->name_en) : ($this->name_en ?: $this->name_ar);
        $data['name'] = $preferred ?: ($this->name_en ?? $this->name_ar ?? '');

        return  $data;
    }
}
