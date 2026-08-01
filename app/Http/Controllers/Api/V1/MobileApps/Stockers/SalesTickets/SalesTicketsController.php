<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Stockers\SalesTickets;

use App\Enum\ProductSerialsStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Product\StoreProductSerialRequest;
use App\Http\Requests\V1\SalesTickets\Mobile\Stock\AssignSerialsRequest;
use App\Http\Requests\V1\SalesTickets\Mobile\Stock\ForwardToDeliveryRequest;
use App\Http\Resources\V1\Products\ProductSerialResource;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\Delivery;
use App\Models\ProductSerial;
use App\Models\SalesOrder;
use App\Services\V1\SalesTickets\SalesOrderWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesTicketsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only([
            // 'status',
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
            ->where('stocker_id', $request->user()?->employable?->id)
            ->whereIn('status', ['to_store', 'to_delivery', 'on_hold'])->filter($filters);
        $orders = $q->latest()->paginate(15);

        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function assignSerials(SalesOrder $order, AssignSerialsRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $this->authorize('update', $order);

        $data = $request->validated();

        $order->load('items');

        $itemsPayload = $data['items'] ?? [];

        foreach ($itemsPayload as $itemData) {
            $itemId = (int) $itemData['id'];
            $serialId = (int) $itemData['product_serial_id'];

            $item = $order->items()->whereKey($itemId)->first();

            if (! $item) {
                // Item id does not belong to this order
                return $this->validationApiResponse(
                    statusMessage: 'validation_error',
                    errors: ['items' => ['Invalid item for this order']],
                    status: 422
                );
            }

            /** @var \App\Models\ProductSerial $serial */
            $serial = \App\Models\ProductSerial::query()->lockForUpdate()->findOrFail($serialId);

            if ($serial->status !== \App\Enum\ProductSerialsStatusEnum::AVAILABLE->value) {
                return $this->validationApiResponse(
                    statusMessage: 'fail to assign serial',
                    errors: [__('products_serials.responses.unavailable')],
                    status: 400
                );
            }

            $item->product_serial_id = $serial->id;
            $item->save();

            $service->setSerialStatus($serial->id, \App\Enum\ProductSerialsStatusEnum::RESERVED);
        }

        return $this->apiResponse(
            'success',
            __('app.responses.update'),
            null,
            new SalesOrderResource($order->loadParticipants()->load(['items.product', 'items.productSerial'])),
            200
        );
    }

    public function forwardToDelivery(SalesOrder $order, ForwardToDeliveryRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $this->authorize('update', $order);

        $order = $service->assignDelivery($order, $request->delivery_id, $request->input('note'));

        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order), 200);
    }

    public function getDeliveries(Request $request): JsonResponse
    {
        $stocker = $request->user()?->employable;

        $Exhibitions = Delivery::query()->whereHas('branches', function ($q) use ($stocker) {
            $q->where('branch_id', $stocker->current_branch_id);
        })->with(['employee'])->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $Exhibitions,
            status: 200);
    }

    public function getSerials(Request $request): JsonResponse
    {
        $stocker = $request->user()?->employable;

        if (! $stocker?->current_branch_id) {
            return $this->validationApiResponse(
                statusMessage: 'fail',
                errors: ['need current branch'],
                status: 400
            );
        }

        $serials = ProductSerial::query()
            ->where('status', ProductSerialsStatusEnum::AVAILABLE->value)
            ->where('product_id', (int) $request->product_id)
            ->where('branch_id', (int) $stocker->current_branch_id)
            ->where('is_blocked', false)
            ->get(['id', 'serial_number']);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $serials,
            status: 200
        );
    }

    public function createSerial(StoreProductSerialRequest $request): JsonResponse
    {
        $stocker = $request->user()?->employable;

        if (! $stocker?->current_branch_id) {
            return $this->validationApiResponse(
                statusMessage: 'fail',
                errors: ['need current branch'],
                status: 400
            );
        }

        $productSerial = DB::transaction(function () use ($request, $stocker) {
            $data = $request->validated();
            $data['branch_id'] = (int) $stocker->current_branch_id;
            $data['status'] = ProductSerialsStatusEnum::AVAILABLE->value;

            return ProductSerial::query()->create($data);
        });

        return $this->apiResponse(
            statusMessage: 'success',
            message: __('product_serials.responses.create') ?? 'success to create serial',
            data: new ProductSerialResource($productSerial),
            status: 201
        );
    }
}
