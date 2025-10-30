<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Deliveries\SalesTickets;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\SalesOrder;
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
        $q = SalesOrder::query()->with(['items.product','items.productSerial'])
            ->where('delivery_id', $request->user()?->employable?->id)
            ->whereIn('status', ['to_delivery','out_for_delivery']);
        $orders = $q->latest()->paginate(15);
        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function start(SalesOrder $order, SalesOrderWorkflowService $service): JsonResponse
    {
        $order = $service->startDelivery($order);
        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }

    public function complete(SalesOrder $order, SalesOrderWorkflowService $service): JsonResponse
    {
        $order = $service->completeDelivery($order);
        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }
}


