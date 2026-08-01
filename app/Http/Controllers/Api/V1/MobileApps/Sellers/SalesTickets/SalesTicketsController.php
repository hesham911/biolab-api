<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Sellers\SalesTickets;

use App\Enum\ProductSerialsStatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SalesTickets\Mobile\Seller\CreateOrderRequest;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\Customer;
use App\Models\Exhibition;
use App\Models\Product;
use App\Models\ProductSerial;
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
            ->where('seller_id', $request->user()?->employable?->id)->filter($filters);

        $orders = $q->latest()->paginate(15);

        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function show(SalesOrder $order): JsonResponse
    {
        $this->authorize('view', $order);

        $order->loadParticipants(withTimeline: true)->load(['items.product', 'items.productSerial']);

        return $this->apiResponse('success', __('app.responses.show'), null, new SalesOrderResource($order), 200);
    }

    public function store(CreateOrderRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        $data = $request->validated();
        $data['seller_id'] = $request->user()?->employable?->id;
        $order = $service->createFromSeller($data);

        return $this->apiResponse('success', __('app.responses.create'), null, new SalesOrderResource($order), 201);
    }

    public function getProducts(): JsonResponse
    {
        $products = Product::query()
            ->active()
            ->get(['id', 'name_en', 'name_ar']);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $products,
            status: 200);
    }

    public function getSerials(Request $request): JsonResponse
    {
        $productsSerials = ProductSerial::query()
            ->where('status', ProductSerialsStatusEnum::AVAILABLE)
            ->where('product_id', $request->product_id)
            ->get(['id', 'serial_number']);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $productsSerials,
            status: 200);
    }

    public function getExhibitions(Request $request): JsonResponse
    {
        $seller = $request->user()?->employable;

        $Exhibitions = Exhibition::query()->whereHas('branches', function ($q) use ($seller) {
            $q->where('branch_id', $seller->current_branch_id);
        })->with(['employee'])->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $Exhibitions,
            status: 200);
    }

    public function getStockers(Request $request): JsonResponse
    {
        $seller = $request->user()?->employable;

        $stockers = Stocker::query()
            ->whereHas('branches', function ($q) use ($seller) {
                $q->where('branch_id', $seller->current_branch_id);
            })
            ->with(['employee'])
            ->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $stockers,
            status: 200
        );
    }

    public function getCustomers(Request $request): JsonResponse
    {
        $customers = Customer::query()->active()->with('employee')->where('type', 'owner')->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data: $customers,
            status: 200);
    }
}
