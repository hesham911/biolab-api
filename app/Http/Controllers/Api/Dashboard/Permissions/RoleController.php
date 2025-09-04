<?php

namespace App\Http\Controllers\Api\Dashboard\Permissions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Permission\StoreRoleRequest;
use App\Http\Requests\Api\Permission\UpdateRoleRequest;
use App\Http\Resources\V1\Permissions\PermissionCollection;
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
        $permissions = Permission::get();

        return $this->apiResponse(
            'success Data return',
            __('roles.responses.index'),
            null,
            PermissionResource::collection($permissions),
            200
        );
    }

    public function getAllRoles(): JsonResponse
    {
        $data = Role::query()->with('permissions')->paginate(10);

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
