<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Deliveries\SalesTickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SalesTickets\Mobile\Delivery\CompleteDeliveryRequest;
use App\Http\Requests\V1\SalesTickets\Mobile\Delivery\FailDeliveryRequest;
use App\Http\Requests\V1\SalesTickets\Mobile\Delivery\StartDeliveryRequest;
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
        $q = SalesOrder::query()
            ->withParticipants()
            ->with(['items.product', 'items.productSerial'])
            ->where('delivery_id', $request->user()?->employable?->id)
            ->filter($filters);
        $orders = $q->latest()->paginate(15);

        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function start(SalesOrder $order, StartDeliveryRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $this->authorize('update', $order);

        $order = $service->startDelivery($order, $request->input('note'));

        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }

    public function complete(SalesOrder $order, CompleteDeliveryRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $this->authorize('update', $order);

        $order = $service->completeDelivery($order, $request->input('note'));

        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }

    /**
     * Record an unsuccessful delivery attempt. Inventory and the delivery
     * assignment are intentionally left untouched - see failDelivery().
     */
    public function fail(SalesOrder $order, FailDeliveryRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $this->authorize('update', $order);

        $order = $service->failDelivery($order, $request->failureReason(), $request->input('note'));

        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }
}
