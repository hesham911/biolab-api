<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Exhibitions\SalesTickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SalesTickets\Mobile\Exhibition\ForwardToStoreRequest;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\SalesOrder;
use App\Models\Stocker;
use App\Services\V1\SalesTickets\SalesOrderWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesTicketsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            'status',
            'type',
            'priority',
            'source',
            'date_from',
            'date_to',
            'per_page',
            'search',
        ]);
        $q = SalesOrder::query()
            ->withParticipants()
            ->with(['items.product', 'items.productSerial'])
            ->where('exhibition_id', $request->user()?->employable?->id)
            ->filter($filters);
        $orders = $q->latest()->paginate(15);

        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function forwardToStore(SalesOrder $order, ForwardToStoreRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $this->authorize('update', $order);

        $order = $service->forwardToStore($order, $request->stocker_id, $request->input('note'), $request->status);

        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }

    public function getStockers(Request $request): JsonResponse
    {
        $exhibition = $request->user()?->employable;

        $Stocker = Stocker::query()->whereHas('branches', function ($q) use ($exhibition) {
            $q->where('branch_id', $exhibition->current_branch_id);
        })->with(['employee'])->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $Stocker,
            status: 200);
    }
}
