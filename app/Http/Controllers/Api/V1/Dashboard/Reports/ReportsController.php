<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\V1\MetricsService;
use App\Services\V1\PdfReportService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class ReportsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private MetricsService $metricsService,
        private PdfReportService $pdfService
    ) {
        // Middleware is applied in routes
    }

    /**
     * Get ticket metrics and KPIs.
     */
    public function ticketMetrics(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'engineer_id']);
        $metrics = $this->metricsService->getTicketMetrics($filters);

        return $this->apiResponse(
            'success',
            null,
            null,
            $metrics
        );
    }

    /**
     * Get engineer performance metrics.
     */
    public function engineerMetrics(Request $request, int $engineerId): JsonResponse
    {
        $this->authorize('view', \App\Models\Engineer::findOrFail($engineerId));

        $filters = $request->only(['date_from', 'date_to']);
        $metrics = $this->metricsService->getEngineerMetrics($engineerId, $filters);

        return $this->apiResponse(
            'success',
            null,
            null,
            $metrics
        );
    }

    /**
     * Get branch performance metrics.
     */
    public function branchMetrics(Request $request, int $branchId): JsonResponse
    {
        $this->authorize('view', Branch::findOrFail($branchId));

        $filters = $request->only(['date_from', 'date_to']);
        $metrics = $this->metricsService->getBranchMetrics($branchId, $filters);

        return $this->apiResponse(
            'success',
            null,
            null,
            $metrics
        );
    }

    /**
     * Get dashboard metrics.
     */
    public function dashboardMetrics(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);
        $metrics = $this->metricsService->getDashboardMetrics($filters);

        return $this->apiResponse(
            'success',
            null,
            null,
            $metrics
        );
    }

    /**
     * Download branch metrics report as PDF.
     */
    public function downloadBranchReport(Request $request, int $branchId): BinaryFileResponse
    {
        $this->authorize('view', Branch::findOrFail($branchId));

        $filters = $request->only(['date_from', 'date_to']);
        $pdfPath = $this->pdfService->generateBranchMetricsReport($branchId, $filters);

        return response()->download($pdfPath, "branch_metrics_{$branchId}.pdf");
    }

    /**
     * Get checklist options for report forms.
     */
    public function receivedByOptions(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\ReceivedByOption::class);

        $options = \App\Models\ReceivedByOption::active()
            ->orderBy('label')
            ->get(['id', 'label']);

        return $this->apiResponse(
            'success',
            null,
            null,
            $options
        );
    }

    /**
     * Create or update checklist options.
     */
    public function updateReceivedByOptions(Request $request): JsonResponse
    {
        $this->authorize('create', \App\Models\ReceivedByOption::class);

        $request->validate([
            'options' => 'required|array|min:1',
            'options.*.id' => 'sometimes|exists:received_by_options,id',
            'options.*.label' => 'required|string|max:255',
            'options.*.is_active' => 'sometimes|boolean',
        ]);

        $updatedOptions = [];

        foreach ($request->input('options') as $optionData) {
            if (isset($optionData['id'])) {
                // Update existing option
                $option = \App\Models\ReceivedByOption::findOrFail($optionData['id']);
                $option->update([
                    'label' => $optionData['label'],
                    'is_active' => $optionData['is_active'] ?? true,
                ]);
                $updatedOptions[] = $option;
            } else {
                // Create new option
                $option = \App\Models\ReceivedByOption::create([
                    'label' => $optionData['label'],
                    'is_active' => $optionData['is_active'] ?? true,
                ]);
                $updatedOptions[] = $option;
            }
        }

        return $this->apiResponse(
            'success',
            'Received by options updated successfully',
            null,
            $updatedOptions
        );
    }

    /**
     * Get maintenance statistics.
     */
    public function maintenanceStats(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        // Get maintenance statistics
        $stats = [
            'total_maintenance_requests' => \App\Models\Ticket::when($filters['date_from'], function ($query, $date) {
                return $query->whereDate('created_at', '>=', $date);
            })->when($filters['date_to'], function ($query, $date) {
                return $query->whereDate('created_at', '<=', $date);
            })->when($filters['branch_id'], function ($query, $branchId) {
                return $query->where('assigned_branch_id', $branchId);
            })->count(),

            'completed_maintenance' => \App\Models\Ticket::where('status', \App\Enum\TicketStatusEnum::COMPLETED)
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereDate('completed_at', '>=', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereDate('completed_at', '<=', $date);
                })->when($filters['branch_id'], function ($query, $branchId) {
                    return $query->where('assigned_branch_id', $branchId);
                })->count(),

            'pending_maintenance' => \App\Models\Ticket::whereIn('status', [
                \App\Enum\TicketStatusEnum::REQUESTED,
                \App\Enum\TicketStatusEnum::QUEUED,
                \App\Enum\TicketStatusEnum::ASSIGNED,
                \App\Enum\TicketStatusEnum::ACCEPTED,
                \App\Enum\TicketStatusEnum::IN_VISIT,
            ])->when($filters['branch_id'], function ($query, $branchId) {
                return $query->where('assigned_branch_id', $branchId);
            })->count(),

            'urgent_tickets' => \App\Models\Ticket::where('priority', \App\Enum\TicketPriorityEnum::URGENT)
                ->whereIn('status', [
                    \App\Enum\TicketStatusEnum::REQUESTED,
                    \App\Enum\TicketStatusEnum::QUEUED,
                    \App\Enum\TicketStatusEnum::ASSIGNED,
                    \App\Enum\TicketStatusEnum::ACCEPTED,
                    \App\Enum\TicketStatusEnum::IN_VISIT,
                ])->when($filters['branch_id'], function ($query, $branchId) {
                    return $query->where('assigned_branch_id', $branchId);
                })->count(),

            'average_response_time_hours' => $this->metricsService->getTicketMetrics($filters)['response_time_minutes'] 
                ? round($this->metricsService->getTicketMetrics($filters)['response_time_minutes'] / 60, 2) 
                : null,

            'mttr_hours' => $this->metricsService->getTicketMetrics($filters)['mttr_hours'],
        ];

        return $this->apiResponse(
            'success',
            null,
            null,
            $stats
        );
    }
}