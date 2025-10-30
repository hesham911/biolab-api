<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Organizations;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Organizations\StoreOrganizationTypeRequest;
use App\Http\Requests\V1\Organizations\UpdateOrganizationTypeRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Http\Resources\V1\organizations\OrganizationTypeResource;
use App\Models\OrganizationType;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class OrganizationTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $OrganizationTypes = OrganizationType::query()
            ->forRole('client')
            ->orderByDesc('id')
            ->get();

        return $this->apiResponse(
            'success Data return',
            __('organizationTypes.responses.index'),
            null,
            OrganizationTypeResource::collection($OrganizationTypes),
            200
        );
    }

    public function store(StoreOrganizationTypeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $code = Str::of($request->name_en)
            ->trim()
            ->replace(' ', '_');
        $data['code'] = $code;
        $organizationType = OrganizationType::query()->create($data);

        return $this->apiResponse(
            'success Data return',
            __('organizationTypes.responses.create'),
            null,
            new OrganizationTypeResource($organizationType),
            201
        );
    }

    public function update(UpdateOrganizationTypeRequest $request, OrganizationType $organizationType): JsonResponse
    {
        $organizationType->update($request->validated());

        return $this->apiResponse(
            'success Data return',
            __('organizationTypes.responses.update'),
            null,
            new OrganizationTypeResource($organizationType),
            200
        );
    }

    public function updateStatus(OrganizationType $organizationType, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($organizationType, $value);
        $current = (bool) $organizationType->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new BranchResource($organizationType->fresh()),
            200
        );
    }
}
