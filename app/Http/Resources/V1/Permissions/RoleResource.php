<?php

namespace App\Http\Resources\V1\Permissions;

use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'slug_en'    => $this->slug_en ?? null,
            'slug_ar'    => $this->slug_ar ?? null,
            'guard_name' => $this->guard_name,
            'type'       => $this->type ?? null,
            'is_general' => (bool) ($this->is_general ?? false),

            'permissions' => $this->whenLoaded('permissions', function () {
                return $this->permissions->map(fn ($p) => [
                    'id'   => $p->id,
                    'name' => $p->name,
                    // لو عندك أعمدة إضافية:
                    'slug_en'    => $p->slug_en ?? null,
                    'slug_ar'    => $p->slug_ar ?? null,
                    'guard_name' => $p->guard_name,
                ]);
            }),
        ];
    }
}
