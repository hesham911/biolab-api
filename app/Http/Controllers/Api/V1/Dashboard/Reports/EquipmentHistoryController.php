<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TicketResource;
use App\Models\ProductSerial;
use App\Services\V1\MetricsService;
use App\Services\V1\PdfReportService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EquipmentHistoryController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private MetricsService $metricsService,
        private PdfReportService $pdfService
    ) {
        // Middleware is applied in routes
    }

    /**
     * Get maintenance history for a specific equipment.
     */
    public function tickets(Request $request, int $serialId): AnonymousResourceCollection
    {
        $this->authorize('view', ProductSerial::findOrFail($serialId));

        $tickets = \App\Models\Ticket::with([
            'customer.employee',
            'assignedEngineer.employee',
            'assignedBranch',
            'visits.reportForm',
            'clientRequestDetails',
        ])
            ->where('product_serial_id', $serialId)
            ->orderBy('created_at', 'desc')
            ->paginate($request->query('per_page', 15));

        return TicketResource::collection($tickets);
    }

    /**
     * Get equipment metrics and history.
     */
    public function metrics(Request $request, int $serialId): JsonResponse
    {
        $this->authorize('view', ProductSerial::findOrFail($serialId));

        $metrics = $this->metricsService->getEquipmentMetrics($serialId);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Equipment metrics fetched successfully.',
            errors: null,
            data: $metrics
        );
    }

    public function downloadReport(Request $request, int $serialId): BinaryFileResponse
    {
        $this->authorize('view', ProductSerial::findOrFail($serialId));

        $pdfPath = $this->pdfService->generateEquipmentHistoryReport($serialId);

        return response()->download($pdfPath, "equipment_history_{$serialId}.pdf");
    }

    /**
     * Get equipment requiring attention.
     */
    public function requiringAttention(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ProductSerial::class);

        // Get equipment that hasn't been maintained in the last 30 days
        $equipmentRequiringAttention = ProductSerial::whereHas('tickets', function ($query) {
            $query->where('status', \App\Enum\TicketStatusEnum::COMPLETE);
        })
            ->with(['product', 'organization', 'equipmentHistory'])
            ->get()
            ->filter(function ($equipment) {
                $lastMaintenance = $equipment->equipmentHistory?->last_completed_at;
                if (! $lastMaintenance) {
                    return true; // Never maintained
                }

                return $lastMaintenance->diffInDays(now()) > 30;
            })
            ->map(function ($equipment) {
                return [
                    'id' => $equipment->id,
                    'serial_number' => $equipment->serial_number,
                    'product_name' => $equipment->product->name ?? 'Unknown',
                    'organization_name' => $equipment->organization->name ?? 'Unknown',
                    'last_maintenance' => $equipment->equipmentHistory?->last_completed_at,
                    'days_since_maintenance' => $equipment->equipmentHistory?->last_completed_at
                        ? $equipment->equipmentHistory->last_completed_at->diffInDays(now())
                        : null,
                    'total_visits' => $equipment->equipmentHistory?->total_visits ?? 0,
                ];
            })
            ->values();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Equipment requiring attention fetched successfully.',
            errors: null,
            data: $equipmentRequiringAttention
        );
    }

    /**
     * Get maintenance trends for equipment.
     */
    public function trends(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ProductSerial::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        // Get maintenance trends data
        $trends = \App\Models\Ticket::with(['productSerial.product'])
            ->where('status', \App\Enum\TicketStatusEnum::COMPLETE)
            ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereBusinessDateFrom('completed_at', $filters['date_from']);
            })
            ->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('completed_at', $filters['date_to']);
            })
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            })
            ->get()
            ->groupBy(function ($ticket) {
                return $ticket->completed_at->format('Y-m');
            })
            ->map(function ($tickets, $month) {
                return [
                    'month' => $month,
                    'total_tickets' => $tickets->count(),
                    'equipment_count' => $tickets->pluck('product_serial_id')->unique()->count(),
                    'average_completion_time' => $tickets->avg(function ($ticket) {
                        return $ticket->requested_at && $ticket->completed_at
                            ? $ticket->requested_at->diffInHours($ticket->completed_at)
                            : null;
                    }),
                ];
            })
            ->values();

        return $this->apiResponse(
            statusMessage: 'success',
            message: null,
            errors: null,
            data: $trends
        );
    }
}
