<?php

namespace App\Http\Resources\V1\Admins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'username' => $this->username,
            'type' => $this->type,
            'is_active' => $this->is_active,
            'current_branch_id' => $this->current_branch_id,
            'email_verified_at' => $this->email_verified_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            // Media
            'media' => $this->whenLoaded('media', function () {
                return $this->media;
            }),

            // Phones
            'phones' => $this->whenLoaded('phones', function () {
                return $this->phones;
            }),

            // Branches (for branch admins)
            'branches' => $this->whenLoaded('adminBranches', function () {
                return $this->adminBranches->map(function ($branch) {
                    return [
                        'id' => $branch->id,
                        'name_ar' => $branch->name_ar,
                        'name_en' => $branch->name_en,
                        'assigned_at' => $branch->pivot->assigned_at ?? null,
                    ];
                });
            }),

            // Current Branch
            'current_branch' => $this->whenLoaded('currentBranch', function () {
                return $this->currentBranch ? [
                    'id' => $this->currentBranch->id,
                    'name_ar' => $this->currentBranch->name_ar,
                    'name_en' => $this->currentBranch->name_en,
                ] : null;
            }),

            // Roles
            'roles' => $this->whenLoaded('roles', function () {
                return $this->roles->map(function ($role) {
                    return [
                        'id' => $role->id,
                        'name' => $role->name,
                        'guard_name' => $role->guard_name,
                    ];
                });
            }),

            // Permissions (all permissions including from roles)
            'permissions' => $this->when(
                $this->relationLoaded('roles'),
                function () {
                    return $this->getAllPermissions()->map(function ($permission) {
                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'guard_name' => $permission->guard_name,
                        ];
                    });
                }
            ),
        ];
    }
}
