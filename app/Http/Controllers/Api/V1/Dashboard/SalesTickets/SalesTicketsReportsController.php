<?php

namespace App\Http\Controllers\Api\V1\Dashboard\SalesTickets;

use App\Enum\SalesOrderStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Services\V1\Dashboard\BranchScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aggregate reporting over Sales Orders.
 *
 * These endpoints deliberately do NOT return the normalized participant
 * payload: they are aggregate/summary views, not Sales Order detail endpoints.
 * See the audit's "intentionally excluded" notes.
 */
class SalesTicketsReportsController extends Controller
{
    public function statusSummary(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-show')) {
            return $this->unauthorizedResponse();
        }

        $from = $request->date('from');
        $to = $request->date('to');
        $q = SalesOrder::query();
        BranchScopeService::applyBranchScope($q, $request->user(), 'branch_id');
        if ($from) {
            $q->whereBusinessDateFrom('created_at', $from);
        }
        if ($to) {
            $q->whereBusinessDateTo('created_at', $to);
        }
        $data = [
            'in_progress' => (clone $q)->whereIn('status', ['new', 'to_exhibition', 'to_store', 'to_delivery'])->count(),
            'out_for_delivery' => (clone $q)->where('status', 'out_for_delivery')->count(),
            'delivered' => (clone $q)->where('status', 'delivered')->count(),
            // A failed attempt is neither delivered nor in progress: it is its
            // own bucket so it can never be counted as a success.
            'delivery_failed' => (clone $q)->where('status', SalesOrderStatusEnum::DELIVERY_FAILED->value)->count(),
            'on_hold' => (clone $q)->where('status', 'on_hold')->count(),
            'cancelled' => (clone $q)->where('status', 'cancelled')->count(),
        ];

        return $this->apiResponse('success', __('app.responses.index'), null, $data, 200);
    }

    /**
     * Stage timestamp report.
     *
     * NOTE: this reads the denormalized `*_at` columns on sales_orders - it is
     * a per-stage timestamp summary, NOT the sales_order_events timeline. It
     * cannot show repeated transitions, holds, or who acted. The event timeline
     * is exposed as `timeline` on the Sales Ticket detail endpoint.
     * The route name is retained for backward compatibility.
     */
    public function timeline(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-show')) {
            return $this->unauthorizedResponse();
        }

        $q = SalesOrder::query()->with(['customer.employee', 'branch'])->orderByDesc('requested_at');
        BranchScopeService::applyBranchScope($q, $request->user(), 'branch_id');

        $orders = $q->paginate(20)->through(function ($o) {
            return [
                'code' => $o->code,
                // Customers have no `name` column; the name lives on the
                // related Employee record.
                'customer' => $o->customer?->employee?->name,
                'branch' => $o->branch?->name,
                'requested_at' => optional($o->requested_at)?->toDateTimeString(),
                'exhibition_assigned_at' => optional($o->exhibition_assigned_at)?->toDateTimeString(),
                'store_assigned_at' => optional($o->store_assigned_at)?->toDateTimeString(),
                'delivery_assigned_at' => optional($o->delivery_assigned_at)?->toDateTimeString(),
                'out_for_delivery_at' => optional($o->out_for_delivery_at)?->toDateTimeString(),
                'delivered_at' => optional($o->delivered_at)?->toDateTimeString(),
                'delivery_failed_at' => optional($o->delivery_failed_at)?->toDateTimeString(),
            ];
        });

        return $this->apiResponse('success', __('app.responses.index'), null, $orders, 200);
    }

    public function cycleTime(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('sales-ticket-show')) {
            return $this->unauthorizedResponse();
        }

        $q = SalesOrder::query()->whereNotNull('delivered_at');
        BranchScopeService::applyBranchScope($q, $request->user(), 'branch_id');

        // Kept unpaginated to preserve the existing response contract.
        // `minutes` remains the total order cycle time (requested -> delivered);
        // `delivery_minutes` is additive and covers the delivery leg only.
        $rows = $q->get(['code', 'requested_at', 'out_for_delivery_at', 'delivered_at'])->map(function ($o) {
            $minutes = $o->requested_at && $o->delivered_at ? $o->requested_at->diffInMinutes($o->delivered_at) : null;
            $deliveryMinutes = $o->out_for_delivery_at && $o->delivered_at
                ? $o->out_for_delivery_at->diffInMinutes($o->delivered_at)
                : null;

            return [
                'code' => $o->code,
                'minutes' => $minutes,
                'delivery_minutes' => $deliveryMinutes !== null ? (int) $deliveryMinutes : null,
            ];
        });

        return $this->apiResponse('success', __('app.responses.index'), null, $rows, 200);
    }

    private function unauthorizedResponse(): JsonResponse
    {
        return $this->apiResponse(
            'error',
            'غير مصرح لك بالدخول على هذه الصفحة',
            ['غير مصرح لك بالدخول على هذه الصفحة'],
            null,
            403
        );
    }
}
