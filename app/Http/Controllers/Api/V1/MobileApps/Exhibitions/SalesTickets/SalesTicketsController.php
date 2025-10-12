<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Exhibitions\SalesTickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SalesTickets\Mobile\Exhibition\ForwardToStoreRequest;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\SalesOrder;
use App\Services\V1\SalesTickets\SalesOrderWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesTicketsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = SalesOrder::query()->with(['items.product','items.productSerial'])
            ->where('exhibition_id', $request->user()?->employable?->id)
            ->whereIn('status', ['to_exhibition','to_store']);
        $orders = $q->latest()->paginate(15);
        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function forwardToStore(SalesOrder $order, ForwardToStoreRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $order = $service->forwardToStore($order, $request->stocker_id, $request->input('note'));
        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }
}


