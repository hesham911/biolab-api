<?php

namespace App\Http\Controllers\Api\V1\Dashboard\SalesTickets;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesTicketsReportsController extends Controller
{
    public function statusSummary(Request $request): JsonResponse
    {
        $from = $request->date('from');
        $to = $request->date('to');
        $q = SalesOrder::query();
        if ($from) $q->whereDate('created_at','>=',$from);
        if ($to) $q->whereDate('created_at','<=',$to);
        $data = [
            'in_progress' => (clone $q)->whereIn('status', ['new','to_exhibition','to_store','to_delivery'])->count(),
            'out_for_delivery' => (clone $q)->where('status','out_for_delivery')->count(),
            'delivered' => (clone $q)->where('status','delivered')->count(),
        ];
        return $this->apiResponse('success', __('app.responses.index'), null, $data, 200);
    }

    public function timeline(Request $request): JsonResponse
    {
        $q = SalesOrder::query()->with(['customer','branch'])->orderByDesc('requested_at');
        $orders = $q->paginate(20)->through(function ($o) {
            return [
                'code' => $o->code,
                'customer' => $o->customer?->name,
                'branch' => $o->branch?->name,
                'requested_at' => optional($o->requested_at)?->toDateTimeString(),
                'exhibition_assigned_at' => optional($o->exhibition_assigned_at)?->toDateTimeString(),
                'store_assigned_at' => optional($o->store_assigned_at)?->toDateTimeString(),
                'delivery_assigned_at' => optional($o->delivery_assigned_at)?->toDateTimeString(),
                'out_for_delivery_at' => optional($o->out_for_delivery_at)?->toDateTimeString(),
                'delivered_at' => optional($o->delivered_at)?->toDateTimeString(),
            ];
        });
        return $this->apiResponse('success', __('app.responses.index'), null, $orders, 200);
    }

    public function cycleTime(Request $request): JsonResponse
    {
        $q = SalesOrder::query()->whereNotNull('delivered_at');
        $rows = $q->get()->map(function ($o) {
            $minutes = $o->requested_at && $o->delivered_at ? $o->requested_at->diffInMinutes($o->delivered_at) : null;
            return [ 'code' => $o->code, 'minutes' => $minutes ];
        });
        return $this->apiResponse('success', __('app.responses.index'), null, $rows, 200);
    }
}


