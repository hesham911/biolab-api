<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Organizations;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Organizations\StoreOrganizationTypeRequest;
use App\Http\Requests\V1\Organizations\UpdateOrganizationTypeRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Http\Resources\V1\organizations\OrganizationTypeResource;
use App\Models\OrganizationType;
use App\Services\V1\Delete\OrganizationTypeDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrganizationTypeController extends Controller
{
    public function __construct(
        private readonly OrganizationTypeDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-type-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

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
        if (! $request->user()->hasPermissionTo('organization-type-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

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
        if (! $request->user()->hasPermissionTo('organization-type-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $organizationType->update($request->validated());

        return $this->apiResponse(
            'success Data return',
            __('organizationTypes.responses.update'),
            null,
            new OrganizationTypeResource($organizationType),
            200
        );
    }

    public function updateStatus(Request $request, OrganizationType $organizationType, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-type-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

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

    public function destroy(Request $request, OrganizationType $organizationType): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-type-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        if (! $this->deletionService->canDelete($organizationType)) {
            $errors = $this->deletionService->getDeletionErrors($organizationType);

            return $this->apiResponse(
                'error',
                'لا يمكن حذف نوع العميل',
                $errors,
                null,
                422
            );
        }

        $organizationType->delete();

        return $this->apiResponse(
            'success Data return',
            __('organizationTypes.responses.delete') ?? 'تم الحذف بنجاح',
            null,
            null,
            200
        );
    }
}
