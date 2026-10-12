<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Branches;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Branch\StoreBranchRequest;
use App\Http\Requests\V1\Branch\UpdateBranchRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Models\Branch;
use App\Models\City;
use App\Models\Organization;
use App\Services\V1\Delete\BranchDeletionService;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BranchController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
        private readonly BranchDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('branch-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $branches = Branch::query()
            ->vendor()
            ->with(['media', 'phones'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.index'),
            null,
            BranchResource::collection($branches),
            200
        );
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('branch-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $branch->load(['media', 'phones']);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.show'),
            null,
            new BranchResource($data),
            200
        );
    }

    public function store(StoreBranchRequest $request, PhoneService $phones): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('branch-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $city = City::query()->findOrFail($request->city_id);

        $branch = DB::transaction(function () use ($request, $city, $phones) {
            $organization = Organization::query()->where('role', 'vendor')->whereHas('type', function ($q) {
                $q->where('code', 'service_provider');
            })->first();
            // إنشاء الفرع
            $data = $request->safe()->except(['image', 'phone', 'phones', 'is_array', 'number', 'country_code', 'type', 'is_primary', 'e164']);
            $data['state_id'] = $city->state_id;
            $data['country_id'] = $city->country_id;
            $data['organization_id'] = $organization->id;

            /** @var Branch $branch */
            $branch = Branch::query()->create($data);

            // الصورة
            if ($request->hasFile('image')) {
                $this->uploader->handle(
                    model: $branch,
                    file: $request->file('image')
                );
            }

            $phones->addMany($branch, $request->phones ?? []);

            return $branch;
        });

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.create'),
            null,
            new BranchResource($branch->load(['media', 'phones'])),
            201
        );
    }

    public function update(UpdateBranchRequest $request, Branch $branch, PhoneService $phones): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('branch-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $branch->update($request->safe()->except('image'));

        if ($request->hasFile('image')) {
            $this->updater->handle(
                model: $branch,
                file: $request->file('image'),
                collection: config('media.defaults.collection', 'images'),
                replaceMediaId: $request->integer('media_id') ?: null
            );
        }

        if ($request->has('phones')) {
            $branch->phones()->delete();

            $phonesData = $request->validated('phones', []);
            $phones->addMany($branch, $phonesData);
            if (! $branch->phones()->where('is_primary', true)->exists()) {
                $firstId = $branch->phones()->value('id');
                if ($firstId) {
                    $branch->phones()->update(['is_primary' => false]);
                    $branch->phones()->whereKey($firstId)->update(['is_primary' => true]);
                }
            }
        }

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.update'),
            null,
            new BranchResource($branch->load(['media', 'phones'])),
            200
        );
    }

    public function updateStatus(Request $request, Branch $branch, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('branch-activate')) {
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
            new BranchResource($branch->fresh()),
            200
        );
    }

    public function destroy(Request $request, Branch $branch): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('branch-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $this->authorize('delete', $branch);

        if (! $this->deletionService->canDelete($branch)) {
            $errors = $this->deletionService->getDeletionErrors($branch);

            return $this->apiResponse(
                'error',
                'لا يمكن حذف الفرع',
                $errors,
                null,
                422
            );
        }

        $branch->delete();

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.delete') ?? 'تم الحذف بنجاح',
            null,
            null,
            200
        );
    }
}
