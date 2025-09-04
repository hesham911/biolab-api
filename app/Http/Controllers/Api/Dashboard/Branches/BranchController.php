<?php

namespace App\Http\Controllers\Api\Dashboard\Branches;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Branch\StoreBranchRequest;
use App\Http\Requests\Api\Branch\UpdateBranchRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Models\Branch;
use App\Services\Media\UploadImageService;
use App\Services\Media\UpdateImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nnjeim\World\Models\City;

class BranchController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
    ) {}

    public function index(): JsonResponse
    {
        // eager load للـ media علشان موارد الصور ما تعملش N+1
        $branches = Branch::query()
            ->with('media')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.index'),
            null,
            BranchResource::collection($branches),
            200
        );
    }

    public function show(Request $request,Branch $branch): JsonResponse
    {
        $data = $branch->load('media');
        
        return $this->apiResponse(
            'success Data return',
            __('roles.responses.show'),
            null,
            new BranchResource($data),
            200
        );
    }
    public function store(StoreBranchRequest $request): JsonResponse
    {
        $city = City::query()->where('id',$request->city_id)->first();
        $data = $request->safe()->except('image');
        $data['state_id'] = $city->state_id;
        $data['country_id'] = $city->country_id;

        $branch = Branch::query()->create($data);

        if ($request->hasFile('image')) {
            $this->uploader->handle(
                model: $branch,
                file: $request->file('image')
            );
        }

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.create'),
            null,
            new BranchResource($branch->load('media')),
            201
        );
    }

    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        // حدّث البيانات ماعدا الصورة
        $branch->update($request->safe()->except('image'));

        // لو فيه صورة جديدة: ارفعها واستبدِل القديمة بأمان
        if ($request->hasFile('image')) {
            $this->updater->handle(
                model: $branch,
                file: $request->file('image'),
                collection: config('media.defaults.collection', 'images'),
                replaceMediaId: $request->integer('media_id') ?: null // اختياري
            // باقي الإعدادات تتسحب من config/media.php
            );
        }

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.update'),
            null,
            new BranchResource($branch->load('media')),
            200
        );
    }
}
