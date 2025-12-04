<?php

namespace App\Http\Resources\V1\organizations;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        // Add city and state names for each branch
        if (isset($data['branches']) && is_array($data['branches'])) {
            $data['branches'] = array_map(function ($branch) {
                if (isset($branch['city'])) {
                    $branch['city_name'] = $branch['city']['name'] ?? ($branch['city']['name_ar'] ?? $branch['city']['name_en'] ?? '');
                }
                if (isset($branch['state'])) {
                    $branch['state_name'] = $branch['state']['name'] ?? ($branch['state']['name_ar'] ?? $branch['state']['name_en'] ?? '');
                }
                if (isset($branch['country'])) {
                    $branch['country_name'] = $branch['country']['name'] ?? ($branch['country']['name_ar'] ?? $branch['country']['name_en'] ?? '');
                }
                // Include summary if it exists
                if (isset($branch['summary'])) {
                    // summary is already included
                }

                return $branch;
            }, $data['branches']);
        }

        return $data;
    }
}
