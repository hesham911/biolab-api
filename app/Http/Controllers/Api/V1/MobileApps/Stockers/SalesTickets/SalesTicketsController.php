<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Stockers\SalesTickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SalesTickets\Mobile\Stock\AssignSerialsRequest;
use App\Http\Requests\V1\SalesTickets\Mobile\Stock\ForwardToDeliveryRequest;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\Delivery;
use App\Models\Exhibition;
use App\Models\SalesOrder;
use App\Services\V1\SalesTickets\SalesOrderWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesTicketsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            //'status',
            'type',
            'priority',
            'source',
            'date_from',
            'date_to',
            'per_page',
            'search'
        ]);
        $q = SalesOrder::query()->with(['items.product','items.productSerial'])
            ->where('stocker_id', $request->user()?->employable?->id)
            ->whereIn('status', ['to_store','to_delivery','on_hold'])->filter($filters);
        $orders = $q->latest()->paginate(15);
        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

//    public function assignSerials(SalesOrder $order, AssignSerialsRequest $request): JsonResponse
//    {
//        // For now serials were chosen on creation; endpoint kept for future edits
//        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order->load(['items.product','items.productSerial'])), 200);
//    }

    public function forwardToDelivery(SalesOrder $order, ForwardToDeliveryRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $order = $service->assignDelivery($order, $request->delivery_id, $request->input('note'));
        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }

    public function getDeliveries(Request $request): JsonResponse
    {
        $stocker = $request->user()?->employable;

        $Exhibitions = Delivery::query()->whereHas('branches',function ($q) use($stocker){
            $q->where('branch_id',$stocker->current_branch_id);
        })->with(['employee'])->get();

        return  $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $Exhibitions,
            status: 200);
    }
}


