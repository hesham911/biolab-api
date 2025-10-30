<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Branches;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Branch\StoreBranchRequest;
use App\Http\Requests\V1\Branch\UpdateBranchRequest;
use App\Http\Requests\V1\Phone\StorePhoneRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Models\Branch;
use App\Models\Organization;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Nnjeim\World\Models\City;
use App\Services\V1\Contracts\PhoneServiceInterface;

class BranchController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
    ) {}

    public function index(): JsonResponse
    {
        $branches = Branch::query()
            ->vendor()
            ->with(['media','phones'])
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
        $data = $branch->load(['media','phones']);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.show'),
            null,
            new BranchResource($data),
            200
        );
    }

    public function store(StoreBranchRequest $request,  PhoneService $phones): JsonResponse
    {
        $city = City::query()->findOrFail($request->city_id);

        $branch = DB::transaction(function () use ($request, $city, $phones) {
            $organization =   Organization::query()->where('role','vendor')->whereHas('type',function ($q){
                $q->where('code','service_provider');
            })->first();
            // إنشاء الفرع
            $data = $request->safe()->except(['image','phone','phones','is_array','number','country_code','type','is_primary','e164']);
            $data['state_id']   = $city->state_id;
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
            new BranchResource($branch->load(['media','phones'])),
            201
        );
    }

    public function update(UpdateBranchRequest $request, Branch $branch,PhoneService $phones): JsonResponse
    {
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
            if (!$branch->phones()->where('is_primary', true)->exists()) {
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
            new BranchResource($branch->load(['media','phones'])),
            200
        );
    }

    public function updateStatus(Branch $branch, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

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
}
