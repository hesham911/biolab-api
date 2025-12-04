<?php

namespace App\Http\Controllers\Api\V1\Dashboard\ReceivedByOption;

use App\Http\Controllers\Controller;
use App\Models\ReceivedByOption;
use App\Services\V1\Delete\ReceivedByOptionDeletionService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceivedByOptionController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ReceivedByOptionDeletionService $deletionService,
    ) {}

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', ReceivedByOption::class);

        $options = ReceivedByOption::query()
            ->orderBy('options_en')
            ->orderBy('options_ar')
            ->orderByDesc('id')
            ->get(['id', 'options_en', 'options_ar', 'is_active']);

        return $this->apiResponse('success', null, null, $options);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', ReceivedByOption::class);

        $data = $request->validate([
            'options_en' => 'required_without:options_ar|nullable|string|max:255',
            'options_ar' => 'required_without:options_en|nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ]);

        $option = ReceivedByOption::create([
            'options_en' => $data['options_en'] ?? null,
            'options_ar' => $data['options_ar'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->apiResponse('success', null, null, $option->fresh(), 201);
    }

    public function update(Request $request, ReceivedByOption $receivedByOption): JsonResponse
    {
        $this->authorize('update', $receivedByOption);

        $data = $request->validate([
            'options_en' => 'required_without:options_ar|nullable|string|max:255',
            'options_ar' => 'required_without:options_en|nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ]);

        $receivedByOption->update([
            'options_en' => $data['options_en'] ?? $receivedByOption->options_en,
            'options_ar' => $data['options_ar'] ?? $receivedByOption->options_ar,
            'is_active' => $data['is_active'] ?? $receivedByOption->is_active,
        ]);

        return $this->apiResponse('success', null, null, $receivedByOption->fresh());
    }

    public function destroy(ReceivedByOption $receivedByOption): JsonResponse
    {
        $this->authorize('delete', $receivedByOption);

        if (! $this->deletionService->canDelete($receivedByOption)) {
            $errors = $this->deletionService->getDeletionErrors($receivedByOption);

            return $this->apiResponse(
                'error',
                'لا يمكن حذف معالجة الصيانة',
                $errors,
                null,
                422
            );
        }

        $receivedByOption->delete();

        return $this->apiResponse('success', 'تم الحذف بنجاح', null, null, 200);
    }
}
