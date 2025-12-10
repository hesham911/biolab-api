<?php

namespace App\Http\Controllers\Api\V1\Dashboard\SalesTickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SalesTickets\Dashboard\AssignDeliveryRequest;
use App\Http\Requests\V1\SalesTickets\Dashboard\CreateOrderRequest;
use App\Http\Resources\V1\SalesTickets\SalesOrderResource;
use App\Models\SalesOrder;
use App\Services\V1\Dashboard\BranchScopeService;
use App\Services\V1\Delete\SalesOrderDeletionService;
use App\Services\V1\SalesTickets\SalesOrderWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesTicketsController extends Controller
{
    public function __construct(
        private readonly SalesOrderDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $q = SalesOrder::query()->with(['customer', 'branch', 'seller', 'exhibition', 'stocker', 'delivery', 'items.product', 'items.productSerial']);

        BranchScopeService::applyBranchScope($q, $request->user(), 'branch_id');

        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        }
        if ($request->filled('branch_id')) {
            $q->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('code')) {
            $q->where('code', 'like', '%'.$request->string('code').'%');
        }
        if ($request->filled('from')) {
            $q->whereDate('created_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('created_at', '<=', $request->date('to'));
        }
        $orders = $q->orderByDesc('id')->paginate(15);

        return $this->apiResponse('success', __('app.responses.index'), null, SalesOrderResource::collection($orders), 200);
    }

    public function show(Request $request, SalesOrder $order): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $order->load(['customer', 'branch', 'seller', 'exhibition', 'stocker', 'delivery', 'items.product', 'items.productSerial', 'events']);

        return $this->apiResponse('success', __('app.responses.show'), null, new SalesOrderResource($order), 200);
    }

    public function store(CreateOrderRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $order = $service->createFromDashboard($request->validated());

        return $this->apiResponse('success', __('app.responses.create'), null, new SalesOrderResource($order), 201);
    }

    public function assignDelivery(SalesOrder $order, AssignDeliveryRequest $request, SalesOrderWorkflowService $service): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-assign-delivery')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $order = $service->assignDelivery($order, $request->delivery_id, $request->input('note'));

        return $this->apiResponse('success', __('app.responses.update'), null, new SalesOrderResource($order->fresh('delivery')), 200);
    }

    public function destroy(Request $request, SalesOrder $order): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        if (! $this->deletionService->canDelete($order)) {
            $errors = $this->deletionService->getDeletionErrors($order);

            return $this->apiResponse(
                'error',
                'لا يمكن حذف طلب المبيعات',
                $errors,
                null,
                422
            );
        }

        $order->delete();

        return $this->apiResponse(
            'success',
            'تم حذف طلب المبيعات بنجاح',
            null,
            null,
            200
        );
    }
}
