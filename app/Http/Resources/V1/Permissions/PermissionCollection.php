<?php

namespace App\Http\Resources\V1\Permissions;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PermissionCollection extends ResourceCollection
{

    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'slug_en'   => $this->slug_en,
            'slug_ar'   => $this->slug_ar,
        ];
    }
}
