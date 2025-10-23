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
    public function downloadBranchReport(Request $request, int $branchId): BinaryFileResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorize('view', Branch::findOrFail($branchId));

        $filters = $request->only(['date_from', 'date_to']);
        // Stream directly to avoid filesystem issues
        return $this->pdfService->streamBranchMetricsReport($branchId, $filters);
    }

    /**
     * Check if branch report can be generated (for UI button enable/disable).
     */
    public function canDownloadBranchReport(Request $request, int $branchId): JsonResponse
    {
        $this->authorize('view', Branch::findOrFail($branchId));
        $filters = $request->only(['date_from', 'date_to']);
        $available = $this->pdfService->canGenerateBranchMetrics($branchId, $filters);
        return $this->apiResponse('success', null, null, ['available' => $available]);
    }

    // ReceivedByOption endpoints moved to Dashboard\ReceivedByOption\ReceivedByOptionController

    /**
     * Get maintenance statistics.
     */
    /**
     * Get tickets awaiting signature.
     */
    public function awaitingSignatureQueue(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['branch_id', 'per_page']);

        $tickets = \App\Models\Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'assignedBranch',
            'visits.reportForm',
            'visits.signatures'
        ])
        ->where('status', \App\Enum\TicketStatusEnum::NEED_SIGNATURE)
        ->when($filters['branch_id'], function ($query, $branchId) {
            return $query->where('assigned_branch_id', $branchId);
        })
        ->orderBy('report_submitted_at', 'asc')
        ->paginate($filters['per_page'] ?? 15);

        return $this->apiResponse(
            'success',
            null,
            null,
            $tickets
        );
    }

    /**
     * Get reject/transfer analysis.
     */
    public function rejectTransferAnalysis(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        $analysis = [
            'reject_reasons' => \App\Models\TicketAction::where('type', 'reject')
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereDate('created_at', '>=', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereDate('created_at', '<=', $date);
                })->whereHas('ticket', function ($query) use ($filters) {
                    $query->when($filters['branch_id'], function ($q, $branchId) {
                        return $q->where('assigned_branch_id', $branchId);
                    });
                })
                ->selectRaw('reason, COUNT(*) as count')
                ->groupBy('reason')
                ->orderByDesc('count')
                ->get(),

            'transfer_reasons' => \App\Models\TicketAction::where('type', 'transfer')
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereDate('created_at', '>=', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereDate('created_at', '<=', $date);
                })->whereHas('ticket', function ($query) use ($filters) {
                    $query->when($filters['branch_id'], function ($q, $branchId) {
                        return $q->where('assigned_branch_id', $branchId);
                    });
                })
                ->selectRaw('reason, COUNT(*) as count')
                ->groupBy('reason')
                ->orderByDesc('count')
                ->get(),

            'engineers_with_most_rejects' => \App\Models\TicketAction::where('type', 'reject')
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereDate('created_at', '>=', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereDate('created_at', '<=', $date);
                })->whereHas('ticket', function ($query) use ($filters) {
                    $query->when($filters['branch_id'], function ($q, $branchId) {
                        return $q->where('assigned_branch_id', $branchId);
                    });
                })
                ->selectRaw('created_by, COUNT(*) as count')
                ->groupBy('created_by')
                ->orderByDesc('count')
                ->limit(10)
                ->with('creator.employee')
                ->get()
                ->map(function ($item) {
                    return [
                        'engineer_id' => $item->created_by,
                        'name' => $item->creator->employee->name ?? 'Unknown',
                        'count' => $item->count,
                    ];
                }),
        ];

        return $this->apiResponse(
            'success',
            null,
            null,
            $analysis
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
            'total_maintenance_requests' => \App\Models\Ticket::when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereDate('created_at', '>=', $filters['date_from']);
            })->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereDate('created_at', '<=', $filters['date_to']);
            })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            })->count(),

            'completed_maintenance' => \App\Models\Ticket::where('status', \App\Enum\TicketStatusEnum::COMPLETE)
                ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                    return $query->whereDate('completed_at', '>=', $filters['date_from']);
                })->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                    return $query->whereDate('completed_at', '<=', $filters['date_to']);
                })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                    return $query->where('assigned_branch_id', $filters['branch_id']);
                })->count(),

            'pending_maintenance' => \App\Models\Ticket::whereIn('status', [
                \App\Enum\TicketStatusEnum::REQUESTED,
                \App\Enum\TicketStatusEnum::ASSIGN,
                \App\Enum\TicketStatusEnum::ACCEPT,
                \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
            ])->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            })->count(),

            'urgent_tickets' => \App\Models\Ticket::where('priority', \App\Enum\TicketPriorityEnum::URGENT)
                ->whereIn('status', [
                    \App\Enum\TicketStatusEnum::REQUESTED,
                    \App\Enum\TicketStatusEnum::ASSIGN,
                    \App\Enum\TicketStatusEnum::ACCEPT,
                    \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
                ])->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                    return $query->where('assigned_branch_id', $filters['branch_id']);
                })->count(),

            'average_response_time_hours' => $this->metricsService->getTicketMetrics($filters)['response_time_minutes'] 
                ? round($this->metricsService->getTicketMetrics($filters)['response_time_minutes'] / 60, 2) 
                : null,

            'mttr_hours' => $this->metricsService->getTicketMetrics($filters)['mttr_hours'],

            'average_rating' => \App\Models\TicketReportSignature::whereHas('ticketVisit.ticket', function ($query) use ($filters) {
                $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                    return $q->whereDate('completed_at', '>=', $filters['date_from']);
                })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                    return $q->whereDate('completed_at', '<=', $filters['date_to']);
                })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                    return $q->where('assigned_branch_id', $filters['branch_id']);
                });
            })->avg('rating'),

            'rating_distribution' => \App\Models\TicketReportSignature::selectRaw('rating, COUNT(*) as count')
                ->whereHas('ticketVisit.ticket', function ($query) use ($filters) {
                    $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                        return $q->whereDate('completed_at', '>=', $filters['date_from']);
                    })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                        return $q->whereDate('completed_at', '<=', $filters['date_to']);
                    })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                        return $q->where('assigned_branch_id', $filters['branch_id']);
                    });
                })
                ->groupBy('rating')
                ->orderBy('rating')
                ->get()
                ->pluck('count', 'rating')
                ->toArray(),
        ];

        return $this->apiResponse(
            'success',
            null,
            null,
            $stats
        );
    }
}