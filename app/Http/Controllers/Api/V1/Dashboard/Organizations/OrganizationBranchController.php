<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Organizations;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Branch\StoreBranchRequest;
use App\Http\Requests\V1\Branch\UpdateBranchRequest;
use App\Http\Resources\V1\organizations\OrganizationBranchResource;
use App\Models\Branch;
use App\Support\Geo\TerritoryResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationBranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $OrganizationBranches = Branch::query()
            ->with(['state', 'city'])
            ->where('organization_id', $request->organization)
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('organizationBranches.responses.index'),
            null,
            OrganizationBranchResource::collection($OrganizationBranches),
            200
        );
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $branch->load(['media', 'phones', 'city', 'state', 'organization', 'customers', 'customers.phones', 'customers.employee']);

        return $this->apiResponse(
            'success Data return',
            __('organizationBranches.responses.show'),
            null,
            new OrganizationBranchResource($data),
            200
        );
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $request->validated();
        $data['organization_id'] = $request->organization_id;
        $territory = TerritoryResolver::byCityIdOrFail($request->city_id);
        $data['country_id'] = $territory['country_id'] ?? null;
        $data['state_id'] = $territory['state_id'] ?? null;

        // لو الفرع تابع لـ Biolab خلي الربط فارغ
        if ((int) $data['organization_id'] === (int) config('branches.vendor_organization_id')) {
            $data['biolab_branch_id'] = null;
        }

        $organizationBranch = Branch::query()->create($data);

        return $this->apiResponse(
            'success Data return',
            __('organizationBranches.responses.create'),
            null,
            new OrganizationBranchResource($organizationBranch),
            201
        );
    }

    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $request->validated();

        // لو الفرع تابع لـ Biolab خلي الربط فارغ
        if ((int) $branch->organization_id === (int) config('branches.vendor_organization_id')) {
            $data['biolab_branch_id'] = null;
        }

        $branch->update($data);

        return $this->apiResponse(
            'success Data return',
            __('organizationBranches.responses.update'),
            null,
            new OrganizationBranchResource($branch),
            200
        );
    }

    public function updateStatus(Request $request, Branch $branch, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        $toggle->toggle($branch, $value);
        $current = (bool) $branch->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new OrganizationBranchResource($branch->fresh()),
            200
        );
    }
}
