<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Permissions;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Permission\StoreRoleRequest;
use App\Http\Requests\V1\Permission\UpdateRoleRequest;
use App\Http\Resources\V1\Permissions\PermissionResource;
use App\Http\Resources\V1\Permissions\RoleCollection;
use App\Http\Resources\V1\Permissions\RoleResource;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function getAllPermissions(): JsonResponse
    {
        $permissions = Permission::all();

        // تجميع الصلاحيات حسب الـ group
        $grouped = [];
        foreach ($permissions as $permission) {
            $groupKey = $permission->group ?? 'other';
            
            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'group' => $groupKey,
                    'group_label_ar' => $permission->group_label_ar ?? 'أخرى',
                    'group_label_en' => $permission->group_label_en ?? 'Other',
                    'permissions' => []
                ];
            }
            
            $grouped[$groupKey]['permissions'][] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'slug_ar' => $permission->slug_ar,
                'slug_en' => $permission->slug_en,
            ];
        }

        // تحويل إلى مصفوفة مرتبة
        $groups = array_values($grouped);

        return $this->apiResponse(
            'success',
            __('roles.responses.index'),
            null,
            $groups,
            200
        );
    }

    public function getAllRoles(): JsonResponse
    {
        $data = Role::query()
            ->with('permissions')
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('roles.responses.index'),
            null,
            new RoleCollection($data),
            200
        );
    }

    public function showRole(Request $request,Role $role): JsonResponse
    {
        $data = $role->load('permissions');

        return $this->apiResponse(
            'success Data return',
            __('roles.responses.show'),
            null,
            new RoleResource($data),
            200
        );
    }

    public function StoreRole(StoreRoleRequest $request): JsonResponse
    {
        $role = Role::firstOrCreate( ['name' => $request->name], $request->safe()->except('permissions'));

        $role->syncPermissions($request->permissions);
        $role->load('permissions');

        return $this->apiResponse(
            'success Data return',
            __('roles.responses.create'),
            null,
            new RoleResource($role),
            200
        );
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $role->update($request->safe()->except('permissions'));

        if ($request->has('permissions')){

            $role->syncPermissions($request->permissions);
        }

        $role->load('permissions');

        return $this->apiResponse(
            'success Data return',
            __('roles.responses.update'),
            null,
            new RoleResource($role),
            200
        );
    }
}
