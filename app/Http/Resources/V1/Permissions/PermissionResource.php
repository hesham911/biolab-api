<?php

namespace App\Http\Resources\V1\Permissions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'slug_en'   => $this->slug_en,
            'slug_ar'   => $this->slug_ar,
            'type'      => $this->type,
            'group'     => $this->group ?? null,
            'group_label_ar' => $this->group_label_ar ?? null,
            'group_label_en' => $this->group_label_en ?? null,
        ];
    }
}
