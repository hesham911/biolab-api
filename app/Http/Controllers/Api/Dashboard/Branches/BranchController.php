<?php

namespace App\Http\Controllers\Api\Dashboard\Branches;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Branch\StoreBranchRequest;
use App\Http\Requests\Api\Branch\UpdateBranchRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;

class BranchController extends Controller
{
    public function index(): JsonResponse
    {
        $branches = Branch::query()->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.index'),
            null,
            BranchResource::collection($branches),
            200
        );
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
       $branch = Branch::query()->create($request->safe());

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.create'),
            null,
            new BranchResource($branch),
            200
        );
    }

    public function update(UpdateBranchRequest $request,Branch $branch)
    {
        $branch->update($request->safe());

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.update'),
            null,
            new BranchResource($branch),
            200
        );
    }
}
