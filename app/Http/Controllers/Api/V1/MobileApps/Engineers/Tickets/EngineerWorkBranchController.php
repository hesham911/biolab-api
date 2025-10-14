<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EngineerWorkBranchController extends Controller
{
    use ApiResponse;

    /**
     * Get all branches assigned to the authenticated engineer.
     */
    public function branches(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $engineer = $user->employable;

        $branches = $engineer->branches()
            ->where('is_active', true)
            ->with(['city', 'state'])
            ->get();

        return BranchResource::collection($branches);
    }

    /**
     * Select a branch for the authenticated engineer to work from.
     */
    public function select(Request $request): JsonResponse
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
        ]);

        $user = $request->user();
        $engineer = $user->employable;
        $branchId = (int) $request->input('branch_id');

        // Verify engineer belongs to this branch
        abort_unless(
            $engineer->branches()->where('branch_id', $branchId)->exists(),
            403,
            'You are not assigned to this branch'
        );

        // Update current branch
        $engineer->update(['current_branch_id' => $branchId]);

        return $this->apiResponse(
            'success',
            __('branches.responses.update'),
            null,
            [
                'current_branch_id' => $branchId,
                'current_branch' => new BranchResource($engineer->currentBranch),
            ]
        );
    }

    /**
     * Get the currently selected branch for the authenticated engineer.
     */
    public function selected(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $engineer->load('currentBranch.city', 'currentBranch.state');

        if (!$engineer->current_branch_id || !$engineer->currentBranch) {
            return $this->apiResponse(
                'success',
                'No branch selected',
                null,
                ['current_branch' => null]
            );
        }

        return $this->apiResponse(
            'success',
            null,
            null,
            [
                'current_branch_id' => $engineer->current_branch_id,
                'current_branch' => new BranchResource($engineer->currentBranch),
            ]
        );
    }
}

