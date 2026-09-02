<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\TicketAction;
use App\Services\V1\MetricsService;
use App\Services\V1\PdfReportService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
            'visits.signatures',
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
            'reject_reasons' => TicketAction::where('type', 'reject')
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereBusinessDateFrom('created_at', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereBusinessDateTo('created_at', $date);
                })->whereHas('ticket', function ($query) use ($filters) {
                    $query->when($filters['branch_id'], function ($q, $branchId) {
                        return $q->where('assigned_branch_id', $branchId);
                    });
                })
                ->selectRaw('reason, COUNT(*) as count')
                ->groupBy('reason')
                ->orderByDesc('count')
                ->get(),

            'transfer_reasons' => TicketAction::where('type', 'transfer')
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereBusinessDateFrom('created_at', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereBusinessDateTo('created_at', $date);
                })->whereHas('ticket', function ($query) use ($filters) {
                    $query->when($filters['branch_id'], function ($q, $branchId) {
                        return $q->where('assigned_branch_id', $branchId);
                    });
                })
                ->selectRaw('reason, COUNT(*) as count')
                ->groupBy('reason')
                ->orderByDesc('count')
                ->get(),

            'engineers_with_most_rejects' => TicketAction::where('type', 'reject')
                ->when($filters['date_from'], function ($query, $date) {
                    return $query->whereBusinessDateFrom('created_at', $date);
                })->when($filters['date_to'], function ($query, $date) {
                    return $query->whereBusinessDateTo('created_at', $date);
                })->whereHas('ticket', function ($query) use ($filters) {
                    $query->when($filters['branch_id'], function ($q, $branchId) {
                        return $q->where('assigned_branch_id', $branchId);
                    });
                })
                ->selectRaw('created_by, COUNT(*) as count')
                ->groupBy('created_by')
                ->orderByDesc('count')
                ->limit(10)
                ->with('creator')
                ->get()
                ->map(function ($item) {
                    return [
                        'engineer_id' => $item->created_by,
                        'name' => $item->creator?->name ?? 'Unknown',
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
                return $query->whereBusinessDateFrom('created_at', $filters['date_from']);
            })->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('created_at', $filters['date_to']);
            })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            })->count(),

            'completed_maintenance' => \App\Models\Ticket::where('status', \App\Enum\TicketStatusEnum::COMPLETE)
                ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                    return $query->whereBusinessDateFrom('completed_at', $filters['date_from']);
                })->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                    return $query->whereBusinessDateTo('completed_at', $filters['date_to']);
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
                    return $q->whereBusinessDateFrom('completed_at', $filters['date_from']);
                })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                    return $q->whereBusinessDateTo('completed_at', $filters['date_to']);
                })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                    return $q->where('assigned_branch_id', $filters['branch_id']);
                });
            })->avg('rating'),

            'rating_distribution' => \App\Models\TicketReportSignature::selectRaw('rating, COUNT(*) as count')
                ->whereHas('ticketVisit.ticket', function ($query) use ($filters) {
                    $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                        return $q->whereBusinessDateFrom('completed_at', $filters['date_from']);
                    })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                        return $q->whereBusinessDateTo('completed_at', $filters['date_to']);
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

    /**
     * Dashboard overview with KPIs.
     */
    public function overview(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'engineer_id', 'customer_id', 'type', 'status']);

        $query = \App\Models\Ticket::query();

        // Apply filters
        if (isset($filters['date_from']) && $filters['date_from']) {
            $query->whereBusinessDateFrom('created_at', $filters['date_from']);
        }
        if (isset($filters['date_to']) && $filters['date_to']) {
            $query->whereBusinessDateTo('created_at', $filters['date_to']);
        }
        if (isset($filters['branch_id']) && $filters['branch_id']) {
            $query->where('assigned_branch_id', $filters['branch_id']);
        }
        if (isset($filters['engineer_id']) && $filters['engineer_id']) {
            $query->where('assigned_engineer_id', $filters['engineer_id']);
        }
        if (isset($filters['customer_id']) && $filters['customer_id']) {
            $query->where('customer_id', $filters['customer_id']);
        }
        if (isset($filters['type']) && $filters['type']) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['status']) && $filters['status']) {
            $query->where('status', $filters['status']);
        }

        $tickets = $query->get();

        // Calculate metrics
        $stats = [
            'total_tickets' => $tickets->count(),
            'tickets_by_status' => [
                'requested' => $tickets->where('status', \App\Enum\TicketStatusEnum::REQUESTED)->count(),
                'assign' => $tickets->where('status', \App\Enum\TicketStatusEnum::ASSIGN)->count(),
                'accept' => $tickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count(),
                'reject' => $tickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
                'transfer' => $tickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
                'need_signature' => $tickets->where('status', \App\Enum\TicketStatusEnum::NEED_SIGNATURE)->count(),
                'complete' => $tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE)->count(),
                'incomplete' => $tickets->where('status', \App\Enum\TicketStatusEnum::INCOMPLETE)->count(),
            ],
            'complete_rate' => $tickets->count() > 0
                ? round(($tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE)->count() / $tickets->count()) * 100, 2)
                : 0,
            'avg_time_to_assign' => $this->calculateAvgTime($tickets, 'requested_at', 'assigned_at'),
            'avg_time_to_accept' => $this->calculateAvgTime($tickets, 'assigned_at', 'accepted_at'),
            'avg_time_to_close' => $this->calculateAvgTime($tickets, 'requested_at', 'completed_at'),
            'awaiting_signature_count' => $tickets->where('status', \App\Enum\TicketStatusEnum::NEED_SIGNATURE)->count(),
            'incomplete_count' => $tickets->where('status', \App\Enum\TicketStatusEnum::INCOMPLETE)->count(),
            'urgent_count' => $tickets->where('priority', \App\Enum\TicketPriorityEnum::URGENT)->count(),
        ];

        return $this->apiResponse('success', null, null, $stats);
    }

    /**
     * Helper to calculate average time between two dates.
     */
    private function calculateAvgTime($tickets, $fromField, $toField): ?float
    {
        $validTickets = $tickets->filter(function ($ticket) use ($fromField, $toField) {
            return $ticket->$fromField && $ticket->$toField;
        });

        if ($validTickets->isEmpty()) {
            return null;
        }

        $totalMinutes = $validTickets->sum(function ($ticket) use ($fromField, $toField) {
            return $ticket->$fromField->diffInMinutes($ticket->$toField);
        });

        return round($totalMinutes / $validTickets->count() / 60, 2); // Return hours
    }

    /**
     * Get tickets over time with status breakdown.
     */
    public function ticketsOverTime(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'interval']);
        $interval = $filters['interval'] ?? 'day'; // day, week, month

        $query = \App\Models\Ticket::query()
            ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereBusinessDateFrom('created_at', $filters['date_from']);
            })
            ->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('created_at', $filters['date_to']);
            })
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            });

        // Group by interval and status
        $format = match ($interval) {
            'week' => '%Y-%u', // ISO week
            'month' => '%Y-%m',
            default => '%Y-%m-%d'
        };

        $tickets = $query->selectRaw("
                DATE_FORMAT(created_at, '{$format}') as period,
                status,
                COUNT(*) as count
            ")
            ->groupBy('period', 'status')
            ->orderBy('period')
            ->get();

        // Transform into chart-friendly format
        $periods = $tickets->pluck('period')->unique()->sort()->values();
        $statuses = \App\Enum\TicketStatusEnum::cases();

        $series = collect($statuses)->map(function ($status) use ($tickets, $periods) {
            return [
                'name' => $status,
                'data' => $periods->map(function ($period) use ($tickets, $status) {
                    return $tickets->where('period', $period)
                        ->where('status', $status)
                        ->first()
                        ?->count ?? 0;
                })->values()->all(),
            ];
        })->values()->all();

        return $this->apiResponse('success', null, null, [
            'periods' => $periods->all(),
            'series' => $series,
        ]);
    }

    /**
     * Get engineer performance metrics.
     */
    public function engineerPerformance(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        $query = \App\Models\Engineer::with(['employee', 'tickets' => function ($query) use ($filters) {
            $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                return $q->whereBusinessDateFrom('created_at', $filters['date_from']);
            })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                return $q->whereBusinessDateTo('created_at', $filters['date_to']);
            });
        }])
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->whereHas('branches', function ($q) use ($filters) {
                    $q->where('branches.id', $filters['branch_id']);
                });
            });

        $engineers = $query->get()->map(function ($engineer) {
            $completedTickets = $engineer->tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

            return [
                'id' => $engineer->id,
                'name' => $engineer->employee?->name ?? 'Unknown',
                'metrics' => [
                    'total_tickets' => $engineer->tickets->count(),
                    'completed_tickets' => $completedTickets->count(),
                    'completion_rate' => $engineer->tickets->count() > 0
                        ? round(($completedTickets->count() / $engineer->tickets->count()) * 100, 2)
                        : 0,
                    'avg_time_to_accept' => $this->calculateAvgTime($engineer->tickets, 'assigned_at', 'accepted_at'),
                    'avg_time_to_complete' => $this->calculateAvgTime($completedTickets, 'accepted_at', 'completed_at'),
                    'avg_rating' => round($completedTickets->avg('rating') ?? 0, 2),
                    'rejected_count' => $engineer->tickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
                    'transferred_count' => $engineer->tickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
                ],
            ];
        })->sortByDesc(function ($engineer) {
            return $engineer['metrics']['completion_rate'];
        })->values();

        return $this->apiResponse('success', null, null, $engineers);
    }

    /**
     * Get branch workload analysis.
     */
    public function branchWorkload(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to']);

        $branches = Branch::with(['tickets' => function ($query) use ($filters) {
            $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                return $q->whereBusinessDateFrom('created_at', $filters['date_from']);
            })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                return $q->whereBusinessDateTo('created_at', $filters['date_to']);
            });
        }, 'engineers'])
            ->get()
            ->map(function ($branch) {
                $activeTickets = $branch->tickets->whereIn('status', [
                    \App\Enum\TicketStatusEnum::REQUESTED,
                    \App\Enum\TicketStatusEnum::ASSIGN,
                    \App\Enum\TicketStatusEnum::ACCEPT,
                    \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
                ]);

                $completedTickets = $branch->tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);
                $availableEngineers = $branch->engineers->where('pivot.is_available', true)->count();

                return [
                    'id' => $branch->id,
                    'name' => $branch->name ?? 'Unknown',
                    'metrics' => [
                        'total_tickets' => $branch->tickets->count(),
                        'active_tickets' => $activeTickets->count(),
                        'completed_tickets' => $completedTickets->count(),
                        'total_engineers' => $branch->engineers->count(),
                        'available_engineers' => $availableEngineers,
                        'tickets_per_engineer' => $availableEngineers > 0
                            ? round($activeTickets->count() / $availableEngineers, 2)
                            : 0,
                        'completion_rate' => $branch->tickets->count() > 0
                            ? round(($completedTickets->count() / $branch->tickets->count()) * 100, 2)
                            : 0,
                        'avg_time_to_assign' => $this->calculateAvgTime($branch->tickets, 'created_at', 'assigned_at'),
                        'avg_time_to_complete' => $this->calculateAvgTime($completedTickets, 'created_at', 'completed_at'),
                    ],
                ];
            })->sortByDesc(function ($branch) {
                return $branch['metrics']['active_tickets'];
            })->values();

        return $this->apiResponse('success', null, null, $branches);
    }

    /**
     * Get customer maintenance summary.
     */
    public function customerMaintenanceSummary(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'customer_id']);

        $query = \App\Models\Customer::with(['employee', 'tickets' => function ($query) use ($filters) {
            $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                return $q->whereBusinessDateFrom('created_at', $filters['date_from']);
            })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                return $q->whereBusinessDateTo('created_at', $filters['date_to']);
            })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                return $q->where('assigned_branch_id', $filters['branch_id']);
            });
        }, 'productSerials.product'])
            ->when(isset($filters['customer_id']) && $filters['customer_id'], function ($query) use ($filters) {
                return $query->where('id', $filters['customer_id']);
            });

        $customers = $query->get()->map(function ($customer) {
            $completedTickets = $customer->tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

            return [
                'id' => $customer->id,
                'name' => $customer->employee?->name ?? 'Unknown',
                'metrics' => [
                    'total_tickets' => $customer->tickets->count(),
                    'completed_tickets' => $completedTickets->count(),
                    'active_tickets' => $customer->tickets->whereIn('status', [
                        \App\Enum\TicketStatusEnum::REQUESTED,
                        \App\Enum\TicketStatusEnum::ASSIGN,
                        \App\Enum\TicketStatusEnum::ACCEPT,
                        \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
                    ])->count(),
                    'equipment_count' => $customer->productSerials->count(),
                    'avg_monthly_tickets' => $customer->tickets->count() > 0
                        ? round($customer->tickets->count() / max(1, $customer->tickets->max('created_at')?->diffInMonths($customer->tickets->min('created_at')) ?? 1), 2)
                        : 0,
                    'avg_rating_given' => round($completedTickets->avg('rating') ?? 0, 2),
                    'most_serviced_equipment' => $customer->tickets
                        ->groupBy('product_serial_id')
                        ->map(function ($tickets) use ($customer) {
                            $firstTicket = $tickets->first();
                            $serial = $firstTicket
                                ? $customer->productSerials->firstWhere('id', $firstTicket->product_serial_id)
                                : null;

                            return [
                                'serial_number' => $serial?->serial_number ?? 'Unknown',
                                'product_name' => $serial?->product?->name ?? 'Unknown',
                                'ticket_count' => $tickets->count(),
                            ];
                        })
                        ->sortByDesc('ticket_count')
                        ->take(5)
                        ->values()
                        ->all(),
                ],
            ];
        })->sortByDesc(function ($customer) {
            return $customer['metrics']['total_tickets'];
        })->values();

        return $this->apiResponse('success', null, null, $customers);
    }

    /**
     * Get equipment history and analysis.
     */
    public function equipmentHistory(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'product_id', 'serial_number']);

        $query = \App\Models\ProductSerial::with(['product', 'tickets' => function ($query) use ($filters) {
            $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                return $q->whereBusinessDateFrom('created_at', $filters['date_from']);
            })->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                return $q->whereBusinessDateTo('created_at', $filters['date_to']);
            })->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                return $q->where('assigned_branch_id', $filters['branch_id']);
            });
        }, 'tickets.visits', 'tickets.reportSignatures'])
            ->when(isset($filters['product_id']) && $filters['product_id'], function ($query) use ($filters) {
                return $query->where('product_id', $filters['product_id']);
            })
            ->when(isset($filters['serial_number']) && $filters['serial_number'], function ($query) use ($filters) {
                return $query->where('serial_number', 'like', '%'.$filters['serial_number'].'%');
            });

        $equipment = $query->get()->map(function ($serial) {
            $completedTickets = $serial->tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

            return [
                'id' => $serial->id,
                'serial_number' => $serial->serial_number,
                'product_name' => $serial->product?->name ?? 'Unknown',
                'metrics' => [
                    'total_tickets' => $serial->tickets->count(),
                    'completed_tickets' => $completedTickets->count(),
                    'active_tickets' => $serial->tickets->whereIn('status', [
                        \App\Enum\TicketStatusEnum::REQUESTED,
                        \App\Enum\TicketStatusEnum::ASSIGN,
                        \App\Enum\TicketStatusEnum::ACCEPT,
                        \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
                    ])->count(),
                    'avg_monthly_tickets' => $serial->tickets->count() > 0
                        ? round($serial->tickets->count() / max(1, $serial->tickets->max('created_at')?->diffInMonths($serial->tickets->min('created_at')) ?? 1), 2)
                        : 0,
                    'avg_time_between_tickets' => $serial->tickets->count() > 1
                        ? round($serial->tickets->sortBy('created_at')->zip($serial->tickets->sortBy('created_at')->skip(1))
                            ->avg(function ($pair) {
                                return $pair[0]->created_at?->diffInDays($pair[1]?->created_at) ?? 0;
                            }), 2)
                        : null,
                    'avg_repair_time' => $this->calculateAvgTime($completedTickets, 'created_at', 'completed_at'),
                    'total_visits' => $serial->tickets->sum(function ($ticket) {
                        return $ticket->visits->count();
                    }),
                    'avg_rating' => round($serial->tickets->avg(function ($ticket) {
                        return $ticket->reportSignatures->avg('rating');
                    }) ?? 0, 2),
                    'maintenance_history' => $serial->tickets
                        ->sortByDesc('created_at')
                        ->take(10)
                        ->map(function ($ticket) {
                            return [
                                'ticket_id' => $ticket->id,
                                'created_at' => $ticket->created_at,
                                'completed_at' => $ticket->completed_at,
                                'status' => $ticket->status,
                                'type' => $ticket->type,
                                'priority' => $ticket->priority,
                                'visits_count' => $ticket->visits->count(),
                                'rating' => round($ticket->reportSignatures->avg('rating') ?? 0, 2),
                            ];
                        })->values()->all(),
                ],
            ];
        })->sortByDesc(function ($equipment) {
            return $equipment['metrics']['total_tickets'];
        })->values();

        return $this->apiResponse('success', null, null, $equipment);
    }

    /**
     * Get SLA compliance metrics.
     */
    public function slaCompliance(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        $query = \App\Models\Ticket::query()
            ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereBusinessDateFrom('created_at', $filters['date_from']);
            })
            ->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('created_at', $filters['date_to']);
            })
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            });

        $tickets = $query->get();
        $completedTickets = $tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

        // Define SLA thresholds (in hours)
        $slaThresholds = [
            'assignment' => [
                \App\Enum\TicketPriorityEnum::URGENT->value => 1,
                \App\Enum\TicketPriorityEnum::NORMAL->value => 4,
            ],
            'acceptance' => [
                \App\Enum\TicketPriorityEnum::URGENT->value => 0.5,
                \App\Enum\TicketPriorityEnum::NORMAL->value => 2,
            ],
            'completion' => [
                \App\Enum\TicketPriorityEnum::URGENT->value => 4,
                \App\Enum\TicketPriorityEnum::NORMAL->value => 24,
            ],
        ];

        // Calculate SLA metrics for each priority
        $slaMetrics = collect(\App\Enum\TicketPriorityEnum::cases())->mapWithKeys(function ($priority) use ($tickets, $completedTickets, $slaThresholds) {
            $priorityValue = $priority->value;
            $priorityTickets = $tickets->where('priority', $priority);
            $completedPriorityTickets = $completedTickets->where('priority', $priority);

            $assignmentCompliance = $priorityTickets->filter(function ($ticket) use ($slaThresholds, $priorityValue) {
                return $ticket->assigned_at &&
                    $ticket->created_at?->diffInHours($ticket->assigned_at) <= $slaThresholds['assignment'][$priorityValue];
            })->count();

            $acceptanceCompliance = $priorityTickets->filter(function ($ticket) use ($slaThresholds, $priorityValue) {
                return $ticket->accepted_at && $ticket->assigned_at &&
                    $ticket->assigned_at->diffInHours($ticket->accepted_at) <= $slaThresholds['acceptance'][$priorityValue];
            })->count();

            $completionCompliance = $completedPriorityTickets->filter(function ($ticket) use ($slaThresholds, $priorityValue) {
                return $ticket->completed_at && $ticket->created_at &&
                    $ticket->created_at?->diffInHours($ticket->completed_at) <= $slaThresholds['completion'][$priorityValue];
            })->count();

            return [$priorityValue => [
                'total_tickets' => $priorityTickets->count(),
                'completed_tickets' => $completedPriorityTickets->count(),
                'sla_thresholds' => [
                    'assignment_hours' => $slaThresholds['assignment'][$priorityValue] ?? 0,
                    'acceptance_hours' => $slaThresholds['acceptance'][$priorityValue] ?? 0,
                    'completion_hours' => $slaThresholds['completion'][$priorityValue] ?? 0,
                ],
                'compliance_rates' => [
                    'assignment' => $priorityTickets->count() > 0
                        ? round(($assignmentCompliance / $priorityTickets->count()) * 100, 2)
                        : 0,
                    'acceptance' => $priorityTickets->count() > 0
                        ? round(($acceptanceCompliance / $priorityTickets->count()) * 100, 2)
                        : 0,
                    'completion' => $completedPriorityTickets->count() > 0
                        ? round(($completionCompliance / $completedPriorityTickets->count()) * 100, 2)
                        : 0,
                ],
                'avg_times' => [
                    'to_assign' => $this->calculateAvgTime($priorityTickets, 'created_at', 'assigned_at'),
                    'to_accept' => $this->calculateAvgTime($priorityTickets, 'assigned_at', 'accepted_at'),
                    'to_complete' => $this->calculateAvgTime($completedPriorityTickets, 'created_at', 'completed_at'),
                ],
            ]];
        })->all();

        // Calculate overall compliance
        $overallMetrics = [
            'total_tickets' => $tickets->count(),
            'completed_tickets' => $completedTickets->count(),
            'overall_compliance' => [
                'assignment' => $tickets->count() > 0
                    ? round(($tickets->filter(function ($ticket) use ($slaThresholds) {
                        return $ticket->assigned_at &&
                            $ticket->created_at?->diffInHours($ticket->assigned_at) <= $slaThresholds['assignment'][$ticket->priority->value];
                    })->count() / $tickets->count()) * 100, 2)
                    : 0,
                'acceptance' => $tickets->count() > 0
                    ? round(($tickets->filter(function ($ticket) use ($slaThresholds) {
                        return $ticket->accepted_at && $ticket->assigned_at &&
                            $ticket->assigned_at->diffInHours($ticket->accepted_at) <= $slaThresholds['acceptance'][$ticket->priority->value];
                    })->count() / $tickets->count()) * 100, 2)
                    : 0,
                'completion' => $completedTickets->count() > 0
                    ? round(($completedTickets->filter(function ($ticket) use ($slaThresholds) {
                        return $ticket->completed_at && $ticket->created_at &&
                            $ticket->created_at?->diffInHours($ticket->completed_at) <= $slaThresholds['completion'][$ticket->priority->value];
                    })->count() / $completedTickets->count()) * 100, 2)
                    : 0,
            ],
        ];

        return $this->apiResponse('success', null, null, [
            'by_priority' => $slaMetrics,
            'overall' => $overallMetrics,
        ]);
    }

    /**
     * Get urgent tickets performance metrics.
     */
    public function urgentTicketsPerformance(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        $query = \App\Models\Ticket::with(['assignedEngineer.employee', 'assignedBranch'])
            ->where('priority', \App\Enum\TicketPriorityEnum::URGENT)
            ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereBusinessDateFrom('created_at', $filters['date_from']);
            })
            ->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('created_at', $filters['date_to']);
            })
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            });

        $tickets = $query->get();
        $completedTickets = $tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

        // Overall metrics
        $metrics = [
            'total_urgent_tickets' => $tickets->count(),
            'completed_urgent_tickets' => $completedTickets->count(),
            'completion_rate' => $tickets->count() > 0
                ? round(($completedTickets->count() / $tickets->count()) * 100, 2)
                : 0,
            'avg_response_time' => $this->calculateAvgTime($tickets, 'created_at', 'assigned_at'),
            'avg_acceptance_time' => $this->calculateAvgTime($tickets, 'assigned_at', 'accepted_at'),
            'avg_completion_time' => $this->calculateAvgTime($completedTickets, 'created_at', 'completed_at'),
            'current_active' => $tickets->whereIn('status', [
                \App\Enum\TicketStatusEnum::REQUESTED,
                \App\Enum\TicketStatusEnum::ASSIGN,
                \App\Enum\TicketStatusEnum::ACCEPT,
                \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
            ])->count(),
        ];

        // Performance by engineer
        $engineerPerformance = $tickets
            ->where('assigned_engineer_id', '!=', null)
            ->groupBy('assigned_engineer_id')
            ->map(function ($engineerTickets) {
                $engineer = $engineerTickets->first()->assignedEngineer;
                $engineerCompleted = $engineerTickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

                return [
                    'engineer_id' => $engineer->id,
                    'name' => $engineer->employee?->name ?? 'Unknown',
                    'metrics' => [
                        'total_assigned' => $engineerTickets->count(),
                        'completed' => $engineerCompleted->count(),
                        'completion_rate' => round(($engineerCompleted->count() / $engineerTickets->count()) * 100, 2),
                        'avg_acceptance_time' => $this->calculateAvgTime($engineerTickets, 'assigned_at', 'accepted_at'),
                        'avg_completion_time' => $this->calculateAvgTime($engineerCompleted, 'accepted_at', 'completed_at'),
                        'rejected' => $engineerTickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
                        'transferred' => $engineerTickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
                    ],
                ];
            })->values()->sortByDesc(function ($engineer) {
                return $engineer['metrics']['completion_rate'];
            })->values();

        // Performance by branch
        $branchPerformance = $tickets
            ->where('assigned_branch_id', '!=', null)
            ->groupBy('assigned_branch_id')
            ->map(function ($branchTickets) {
                $branch = $branchTickets->first()->assignedBranch;
                $branchCompleted = $branchTickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

                return [
                    'branch_id' => $branch->id,
                    'name' => $branch->name ?? 'Unknown',
                    'metrics' => [
                        'total_assigned' => $branchTickets->count(),
                        'completed' => $branchCompleted->count(),
                        'completion_rate' => round(($branchCompleted->count() / $branchTickets->count()) * 100, 2),
                        'avg_assignment_time' => $this->calculateAvgTime($branchTickets, 'created_at', 'assigned_at'),
                        'avg_completion_time' => $this->calculateAvgTime($branchCompleted, 'created_at', 'completed_at'),
                        'current_active' => $branchTickets->whereIn('status', [
                            \App\Enum\TicketStatusEnum::REQUESTED,
                            \App\Enum\TicketStatusEnum::ASSIGN,
                            \App\Enum\TicketStatusEnum::ACCEPT,
                            \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
                        ])->count(),
                    ],
                ];
            })->values()->sortByDesc(function ($branch) {
                return $branch['metrics']['completion_rate'];
            })->values();

        return $this->apiResponse('success', null, null, [
            'overall' => $metrics,
            'by_engineer' => $engineerPerformance,
            'by_branch' => $branchPerformance,
        ]);
    }

    /**
     * Get periodic maintenance coverage metrics.
     */
    public function periodicCoverage(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'customer_id']);

        // Get all product serials that should have periodic maintenance
        $serialsQuery = \App\Models\ProductSerial::with(['product', 'customer.employee'])
            ->where('requires_periodic_maintenance', true)
            ->when(isset($filters['customer_id']) && $filters['customer_id'], function ($query) use ($filters) {
                return $query->where('customer_id', $filters['customer_id']);
            });

        // Get periodic tickets in the date range
        $ticketsQuery = \App\Models\Ticket::where('type', \App\Enum\TicketTypeEnum::PERIODIC)
            ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereBusinessDateFrom('created_at', $filters['date_from']);
            })
            ->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('created_at', $filters['date_to']);
            })
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            });

        $serials = $serialsQuery->get();
        $tickets = $ticketsQuery->get();

        // Calculate coverage metrics
        $metrics = [
            'total_equipment_requiring_maintenance' => $serials->count(),
            'equipment_with_periodic_tickets' => $serials->filter(function ($serial) use ($tickets) {
                return $tickets->where('product_serial_id', $serial->id)->count() > 0;
            })->count(),
            'total_periodic_tickets' => $tickets->count(),
            'completed_periodic_tickets' => $tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE)->count(),
            'avg_completion_time' => $this->calculateAvgTime(
                $tickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE),
                'created_at',
                'completed_at'
            ),
        ];

        // Calculate coverage by customer
        $customerCoverage = $serials->groupBy('customer_id')->map(function ($customerSerials) use ($tickets) {
            $customer = $customerSerials->first()->customer;
            $customerTickets = $tickets->whereIn('product_serial_id', $customerSerials->pluck('id'));
            $completedTickets = $customerTickets->where('status', \App\Enum\TicketStatusEnum::COMPLETE);

            return [
                'customer_id' => $customer->id,
                'name' => $customer->employee?->name ?? 'Unknown',
                'metrics' => [
                    'total_equipment' => $customerSerials->count(),
                    'equipment_with_maintenance' => $customerSerials->filter(function ($serial) use ($tickets) {
                        return $tickets->where('product_serial_id', $serial->id)->count() > 0;
                    })->count(),
                    'coverage_rate' => round(($customerSerials->filter(function ($serial) use ($tickets) {
                        return $tickets->where('product_serial_id', $serial->id)->count() > 0;
                    })->count() / $customerSerials->count()) * 100, 2),
                    'total_tickets' => $customerTickets->count(),
                    'completed_tickets' => $completedTickets->count(),
                    'avg_completion_time' => $this->calculateAvgTime($completedTickets, 'created_at', 'completed_at'),
                    'equipment_list' => $customerSerials->map(function ($serial) use ($tickets) {
                        $serialTickets = $tickets->where('product_serial_id', $serial->id);

                        return [
                            'serial_number' => $serial->serial_number,
                            'product_name' => $serial->product?->name ?? 'Unknown',
                            'has_maintenance' => $serialTickets->count() > 0,
                            'last_maintenance' => $serialTickets->sortByDesc('created_at')->first()?->created_at,
                            'total_visits' => $serialTickets->sum(function ($ticket) {
                                return $ticket->visits->count();
                            }),
                        ];
                    })->values()->all(),
                ],
            ];
        })->values()->sortByDesc(function ($customer) {
            return $customer['metrics']['coverage_rate'];
        })->values();

        return $this->apiResponse('success', null, null, [
            'overall' => $metrics,
            'by_customer' => $customerCoverage,
        ]);
    }

    /**
     * Get maintenance reports archive.
     */
    public function reportsArchive(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only([
            'date_from', 'date_to', 'branch_id', 'engineer_id',
            'customer_id', 'product_id', 'serial_number', 'type',
            'status', 'priority', 'per_page',
        ]);

        $query = \App\Models\TicketVisit::with([
            'ticket.customer.employee',
            'ticket.productSerial.product',
            'ticket.assignedEngineer.employee',
            'ticket.assignedBranch',
            'reportForm',
            'signatures',
        ])
            ->whereHas('ticket', function ($query) use ($filters) {
                $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                    return $q->whereBusinessDateFrom('created_at', $filters['date_from']);
                })
                    ->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                        return $q->whereBusinessDateTo('created_at', $filters['date_to']);
                    })
                    ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                        return $q->where('assigned_branch_id', $filters['branch_id']);
                    })
                    ->when(isset($filters['engineer_id']) && $filters['engineer_id'], function ($q) use ($filters) {
                        return $q->where('assigned_engineer_id', $filters['engineer_id']);
                    })
                    ->when(isset($filters['customer_id']) && $filters['customer_id'], function ($q) use ($filters) {
                        return $q->where('customer_id', $filters['customer_id']);
                    })
                    ->when(isset($filters['product_id']) && $filters['product_id'], function ($q) use ($filters) {
                        return $q->whereHas('productSerial', function ($sq) use ($filters) {
                            return $sq->where('product_id', $filters['product_id']);
                        });
                    })
                    ->when(isset($filters['serial_number']) && $filters['serial_number'], function ($q) use ($filters) {
                        return $q->whereHas('productSerial', function ($sq) use ($filters) {
                            return $sq->where('serial_number', 'like', '%'.$filters['serial_number'].'%');
                        });
                    })
                    ->when(isset($filters['type']) && $filters['type'], function ($q) use ($filters) {
                        return $q->where('type', $filters['type']);
                    })
                    ->when(isset($filters['status']) && $filters['status'], function ($q) use ($filters) {
                        return $q->where('status', $filters['status']);
                    })
                    ->when(isset($filters['priority']) && $filters['priority'], function ($q) use ($filters) {
                        return $q->where('priority', $filters['priority']);
                    });
            })
            ->whereHas('reportForm')
            ->orderBy('created_at', 'desc');

        $visits = $query->paginate($filters['per_page'] ?? 15);

        // Transform the data
        $visits->getCollection()->transform(function ($visit) {
            $ticket = $visit->ticket;

            return [
                'visit_id' => $visit->id,
                'ticket_id' => $ticket->id,
                'visit_date' => $visit->created_at,
                'report_submitted_at' => $visit->report_submitted_at,
                'customer' => [
                    'id' => $ticket->customer->id,
                    'name' => $ticket->customer?->employee?->name ?? 'Unknown',
                ],
                'equipment' => [
                    'serial_number' => $ticket->productSerial->serial_number,
                    'product_name' => $ticket->productSerial?->product?->name ?? 'Unknown',
                ],
                'engineer' => [
                    'id' => $ticket->assignedEngineer->id,
                    'name' => $ticket->assignedEngineer?->employee?->name ?? 'Unknown',
                ],
                'branch' => [
                    'id' => $ticket->assignedBranch->id,
                    'name' => $ticket->assignedBranch?->name ?? 'Unknown',
                ],
                'ticket_details' => [
                    'type' => $ticket->type,
                    'status' => $ticket->status,
                    'priority' => $ticket->priority,
                ],
                'report' => [
                    'id' => $visit->reportForm->id,
                    'has_signature' => $visit->signatures->count() > 0,
                    'rating' => round($visit->signatures->avg('rating') ?? 0, 2),
                    'rating_note' => $visit->signatures->first()?->rating_note,
                    'pdf_url' => $visit->getFirstMedia('report_pdf')?->getUrl(),
                ],
            ];
        });

        return $this->apiResponse('success', null, null, $visits);
    }

    /**
     * Get maintenance quality metrics.
     */
    public function maintenanceQuality(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'engineer_id']);

        $query = \App\Models\Ticket::with(['visits.signatures', 'visits.reportForm'])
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
            ->when(isset($filters['engineer_id']) && $filters['engineer_id'], function ($query) use ($filters) {
                return $query->where('assigned_engineer_id', $filters['engineer_id']);
            });

        $tickets = $query->get();

        // Overall quality metrics
        $metrics = [
            'total_completed_tickets' => $tickets->count(),
            'total_visits' => $tickets->sum(function ($ticket) {
                return $ticket->visits->count();
            }),
            'avg_visits_per_ticket' => $tickets->count() > 0
                ? round($tickets->sum(function ($ticket) {
                    return $ticket->visits->count();
                }) / $tickets->count(), 2)
                : 0,
            'avg_rating' => round($tickets->avg(function ($ticket) {
                return $ticket->visits->avg(function ($visit) {
                    return $visit->signatures->avg('rating');
                });
            }) ?? 0, 2),
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($tickets) {
                return [$rating => $tickets->sum(function ($ticket) use ($rating) {
                    return $ticket->visits->sum(function ($visit) use ($rating) {
                        return $visit->signatures->where('rating', $rating)->count();
                    });
                })];
            })->all(),
            'completion_time_distribution' => [
                'within_1_day' => $tickets->filter(function ($ticket) {
                    return $ticket->created_at?->diffInDays($ticket->completed_at) <= 1;
                })->count(),
                'within_3_days' => $tickets->filter(function ($ticket) {
                    return $ticket->created_at?->diffInDays($ticket->completed_at) <= 3;
                })->count(),
                'within_7_days' => $tickets->filter(function ($ticket) {
                    return $ticket->created_at?->diffInDays($ticket->completed_at) <= 7;
                })->count(),
                'over_7_days' => $tickets->filter(function ($ticket) {
                    return $ticket->created_at?->diffInDays($ticket->completed_at) > 7;
                })->count(),
            ],
            'revisit_rate' => $tickets->count() > 0
                ? round(($tickets->filter(function ($ticket) {
                    return $ticket->visits->count() > 1;
                })->count() / $tickets->count()) * 100, 2)
                : 0,
        ];

        // Quality by type
        $qualityByType = $tickets->groupBy('type')->map(function ($typeTickets, $type) {
            return [
                'type' => $type,
                'total_tickets' => $typeTickets->count(),
                'avg_visits' => round($typeTickets->avg(function ($ticket) {
                    return $ticket->visits->count();
                }), 2),
                'avg_rating' => round($typeTickets->avg(function ($ticket) {
                    return $ticket->visits->avg(function ($visit) {
                        return $visit->signatures->avg('rating');
                    });
                }) ?? 0, 2),
                'avg_completion_time' => $this->calculateAvgTime($typeTickets, 'created_at', 'completed_at'),
                'revisit_rate' => round(($typeTickets->filter(function ($ticket) {
                    return $ticket->visits->count() > 1;
                })->count() / $typeTickets->count()) * 100, 2),
            ];
        })->values();

        // Common feedback themes (from rating notes)
        $feedbackThemes = $tickets->flatMap(function ($ticket) {
            return $ticket->visits->flatMap(function ($visit) {
                return $visit->signatures->pluck('rating_note')->filter();
            });
        })->filter()->countBy()->sortDesc()->take(10);

        return $this->apiResponse('success', null, null, [
            'overall' => $metrics,
            'by_type' => $qualityByType,
            'common_feedback' => $feedbackThemes,
        ]);
    }

    /**
     * Get ticket timeline audit data.
     */
    public function timelineAudit(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'engineer_id', 'customer_id', 'type', 'status']);

        $query = \App\Models\TicketTimeline::with([
            'ticket.customer.employee',
            'ticket.productSerial.product',
            'ticket.assignedEngineer.employee',
            'ticket.assignedBranch',
            'actionBy',
        ])
            ->whereHas('ticket', function ($query) use ($filters) {
                $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                    return $q->whereBusinessDateFrom('created_at', $filters['date_from']);
                })
                    ->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                        return $q->whereBusinessDateTo('created_at', $filters['date_to']);
                    })
                    ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                        return $q->where('assigned_branch_id', $filters['branch_id']);
                    })
                    ->when(isset($filters['engineer_id']) && $filters['engineer_id'], function ($q) use ($filters) {
                        return $q->where('assigned_engineer_id', $filters['engineer_id']);
                    })
                    ->when(isset($filters['customer_id']) && $filters['customer_id'], function ($q) use ($filters) {
                        return $q->where('customer_id', $filters['customer_id']);
                    })
                    ->when(isset($filters['type']) && $filters['type'], function ($q) use ($filters) {
                        return $q->where('type', $filters['type']);
                    })
                    ->when(isset($filters['status']) && $filters['status'], function ($q) use ($filters) {
                        return $q->where('status', $filters['status']);
                    });
            })
            ->orderBy('created_at', 'desc');

        // Get timeline entries
        $timeline = $query->get()->map(function ($entry) {
            $ticket = $entry->ticket;

            return [
                'timeline_id' => $entry->id,
                'ticket_id' => $ticket->id,
                'timestamp' => $entry->created_at,
                'status_change' => [
                    'from' => $entry->status_from,
                    'to' => $entry->status_to,
                ],
                'action_by' => [
                    'type' => $entry->action_by_type,
                    'id' => $entry->action_by_id,
                    'name' => $entry->actionBy?->employee?->name ?? 'System',
                ],
                'notes' => $entry->notes,
                'ticket_details' => [
                    'customer' => [
                        'id' => $ticket->customer->id,
                        'name' => $ticket->customer?->employee?->name ?? 'Unknown',
                    ],
                    'equipment' => [
                        'serial_number' => $ticket->productSerial->serial_number,
                        'product_name' => $ticket->productSerial?->product?->name ?? 'Unknown',
                    ],
                    'type' => $ticket->type,
                    'priority' => $ticket->priority,
                ],
            ];
        });

        // Calculate audit metrics
        $metrics = [
            'total_status_changes' => $timeline->count(),
            'status_distribution' => $timeline->groupBy('status_change.to')->map->count(),
            'actor_distribution' => $timeline->groupBy('action_by.type')->map->count(),
            'avg_time_in_status' => $this->calculateStatusDwellTimes($timeline),
            'common_transition_paths' => $this->analyzeTransitionPaths($timeline),
        ];

        return $this->apiResponse('success', null, null, [
            'metrics' => $metrics,
            'timeline' => $timeline,
        ]);
    }

    /**
     * Helper to calculate average time spent in each status.
     */
    private function calculateStatusDwellTimes($timeline): array
    {
        $dwellTimes = [];
        $timeline = $timeline->sortBy('timestamp');

        foreach ($timeline->groupBy('ticket_id') as $ticketTimeline) {
            $lastTimestamp = null;
            $lastStatus = null;

            foreach ($ticketTimeline as $entry) {
                if ($lastTimestamp && $lastStatus) {
                    $minutes = $lastTimestamp->diffInMinutes($entry['timestamp']);
                    if (! isset($dwellTimes[$lastStatus])) {
                        $dwellTimes[$lastStatus] = ['total_minutes' => 0, 'count' => 0];
                    }
                    $dwellTimes[$lastStatus]['total_minutes'] += $minutes;
                    $dwellTimes[$lastStatus]['count']++;
                }
                $lastTimestamp = $entry['timestamp'];
                $lastStatus = $entry['status_change']['to'];
            }
        }

        // Convert to averages
        return collect($dwellTimes)->map(function ($data) {
            return round($data['total_minutes'] / $data['count'] / 60, 2); // Convert to hours
        })->all();
    }

    /**
     * Helper to analyze common status transition paths.
     */
    private function analyzeTransitionPaths($timeline): array
    {
        $paths = [];
        foreach ($timeline->groupBy('ticket_id') as $ticketTimeline) {
            $path = [];
            foreach ($ticketTimeline->sortBy('timestamp') as $entry) {
                $path[] = $entry['status_change']['to'];
            }
            $pathKey = implode(' → ', $path);
            if (! isset($paths[$pathKey])) {
                $paths[$pathKey] = 0;
            }
            $paths[$pathKey]++;
        }

        return collect($paths)
            ->sortDesc()
            ->take(10)
            ->all();
    }

    /**
     * Get assignment effectiveness metrics.
     */
    public function assignmentEffectiveness(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id']);

        $query = \App\Models\Ticket::with(['assignedEngineer.employee', 'assignedBranch', 'actions'])
            ->whereNotNull('assigned_engineer_id')
            ->when(isset($filters['date_from']) && $filters['date_from'], function ($query) use ($filters) {
                return $query->whereBusinessDateFrom('assigned_at', $filters['date_from']);
            })
            ->when(isset($filters['date_to']) && $filters['date_to'], function ($query) use ($filters) {
                return $query->whereBusinessDateTo('assigned_at', $filters['date_to']);
            })
            ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($query) use ($filters) {
                return $query->where('assigned_branch_id', $filters['branch_id']);
            });

        $tickets = $query->get();

        // Overall metrics
        $metrics = [
            'total_assignments' => $tickets->count(),
            'accepted_assignments' => $tickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count(),
            'rejected_assignments' => $tickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
            'transferred_assignments' => $tickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
            'avg_time_to_accept' => $this->calculateAvgTime(
                $tickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT),
                'assigned_at',
                'accepted_at'
            ),
            'avg_time_to_reject' => $this->calculateAvgTime(
                $tickets->where('status', \App\Enum\TicketStatusEnum::REJECT),
                'assigned_at',
                'rejected_at'
            ),
            'acceptance_rate' => $tickets->count() > 0
                ? round(($tickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count() / $tickets->count()) * 100, 2)
                : 0,
        ];

        // Engineer metrics
        $engineerMetrics = $tickets->groupBy('assigned_engineer_id')->map(function ($engineerTickets) {
            $engineer = $engineerTickets->first()->assignedEngineer;

            return [
                'engineer_id' => $engineer->id,
                'name' => $engineer->employee?->name ?? 'Unknown',
                'metrics' => [
                    'total_assignments' => $engineerTickets->count(),
                    'accepted' => $engineerTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count(),
                    'rejected' => $engineerTickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
                    'transferred' => $engineerTickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
                    'acceptance_rate' => round(($engineerTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count() / $engineerTickets->count()) * 100, 2),
                    'avg_time_to_accept' => $this->calculateAvgTime(
                        $engineerTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT),
                        'assigned_at',
                        'accepted_at'
                    ),
                    'common_reject_reasons' => $engineerTickets
                        ->flatMap(function ($ticket) {
                            return $ticket->actions->where('type', 'reject')->pluck('reason');
                        })
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->take(5)
                        ->all(),
                ],
            ];
        })->values()->sortByDesc(function ($engineer) {
            return $engineer['metrics']['acceptance_rate'];
        })->values();

        // Branch metrics
        $branchMetrics = $tickets->groupBy('assigned_branch_id')->map(function ($branchTickets) {
            $branch = $branchTickets->first()->assignedBranch;

            return [
                'branch_id' => $branch->id,
                'name' => $branch->name ?? 'Unknown',
                'metrics' => [
                    'total_assignments' => $branchTickets->count(),
                    'accepted' => $branchTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count(),
                    'rejected' => $branchTickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
                    'transferred' => $branchTickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
                    'acceptance_rate' => round(($branchTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count() / $branchTickets->count()) * 100, 2),
                    'avg_time_to_accept' => $this->calculateAvgTime(
                        $branchTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT),
                        'assigned_at',
                        'accepted_at'
                    ),
                    'common_reject_reasons' => $branchTickets
                        ->flatMap(function ($ticket) {
                            return $ticket->actions->where('type', 'reject')->pluck('reason');
                        })
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->take(5)
                        ->all(),
                ],
            ];
        })->values()->sortByDesc(function ($branch) {
            return $branch['metrics']['acceptance_rate'];
        })->values();

        // Priority-based metrics
        $priorityMetrics = $tickets->groupBy('priority')->map(function ($priorityTickets, $priority) {
            return [
                'priority' => $priority,
                'total_assignments' => $priorityTickets->count(),
                'accepted' => $priorityTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count(),
                'rejected' => $priorityTickets->where('status', \App\Enum\TicketStatusEnum::REJECT)->count(),
                'transferred' => $priorityTickets->where('status', \App\Enum\TicketStatusEnum::TRANSFER)->count(),
                'acceptance_rate' => round(($priorityTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT)->count() / $priorityTickets->count()) * 100, 2),
                'avg_time_to_accept' => $this->calculateAvgTime(
                    $priorityTickets->where('status', \App\Enum\TicketStatusEnum::ACCEPT),
                    'assigned_at',
                    'accepted_at'
                ),
            ];
        })->values();

        return $this->apiResponse('success', null, null, [
            'overall' => $metrics,
            'by_engineer' => $engineerMetrics,
            'by_branch' => $branchMetrics,
            'by_priority' => $priorityMetrics,
        ]);
    }

    /**
     * Get customer satisfaction proxy metrics.
     */
    public function customerSatisfactionProxy(Request $request): JsonResponse
    {
        $this->authorize('viewAny', \App\Models\Ticket::class);

        $filters = $request->only(['date_from', 'date_to', 'branch_id', 'customer_id']);

        $query = \App\Models\TicketReportSignature::with([
            'ticketVisit.ticket.customer.employee',
            'ticketVisit.ticket.productSerial.product',
            'ticketVisit.ticket.assignedEngineer.employee',
            'ticketVisit.ticket.assignedBranch',
        ])
            ->whereHas('ticketVisit.ticket', function ($query) use ($filters) {
                $query->when(isset($filters['date_from']) && $filters['date_from'], function ($q) use ($filters) {
                    return $q->whereBusinessDateFrom('completed_at', $filters['date_from']);
                })
                    ->when(isset($filters['date_to']) && $filters['date_to'], function ($q) use ($filters) {
                        return $q->whereBusinessDateTo('completed_at', $filters['date_to']);
                    })
                    ->when(isset($filters['branch_id']) && $filters['branch_id'], function ($q) use ($filters) {
                        return $q->where('assigned_branch_id', $filters['branch_id']);
                    })
                    ->when(isset($filters['customer_id']) && $filters['customer_id'], function ($q) use ($filters) {
                        return $q->where('customer_id', $filters['customer_id']);
                    });
            });

        $signatures = $query->get();

        // Overall satisfaction metrics
        $metrics = [
            'total_ratings' => $signatures->count(),
            'avg_rating' => round($signatures->avg('rating'), 2),
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($signatures) {
                return [$rating => $signatures->where('rating', $rating)->count()];
            })->all(),
            'trend' => $signatures->groupBy(function ($signature) {
                return $signature->created_at?->format('Y-m');
            })->map(function ($monthSignatures) {
                return [
                    'count' => $monthSignatures->count(),
                    'avg_rating' => round($monthSignatures->avg('rating'), 2),
                ];
            })->sortKeys(),
        ];

        // Customer satisfaction metrics
        $customerMetrics = $signatures->groupBy('ticketVisit.ticket.customer_id')->map(function ($customerSignatures) {
            $customer = $customerSignatures->first()->ticketVisit->ticket->customer;

            return [
                'customer_id' => $customer->id,
                'name' => $customer->employee?->name ?? 'Unknown',
                'metrics' => [
                    'total_ratings' => $customerSignatures->count(),
                    'avg_rating' => round($customerSignatures->avg('rating'), 2),
                    'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($customerSignatures) {
                        return [$rating => $customerSignatures->where('rating', $rating)->count()];
                    })->all(),
                    'trend' => $customerSignatures->groupBy(function ($signature) {
                        return $signature->created_at?->format('Y-m');
                    })->map(function ($monthSignatures) {
                        return [
                            'count' => $monthSignatures->count(),
                            'avg_rating' => round($monthSignatures->avg('rating'), 2),
                        ];
                    })->sortKeys(),
                    'common_feedback' => $customerSignatures
                        ->pluck('rating_note')
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->take(5)
                        ->all(),
                ],
            ];
        })->values()->sortByDesc(function ($customer) {
            return $customer['metrics']['avg_rating'];
        })->values();

        // Engineer satisfaction metrics
        $engineerMetrics = $signatures->groupBy('ticketVisit.ticket.assigned_engineer_id')->map(function ($engineerSignatures) {
            $engineer = $engineerSignatures->first()->ticketVisit->ticket->assignedEngineer;

            return [
                'engineer_id' => $engineer->id,
                'name' => $engineer->employee?->name ?? 'Unknown',
                'metrics' => [
                    'total_ratings' => $engineerSignatures->count(),
                    'avg_rating' => round($engineerSignatures->avg('rating'), 2),
                    'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($engineerSignatures) {
                        return [$rating => $engineerSignatures->where('rating', $rating)->count()];
                    })->all(),
                    'trend' => $engineerSignatures->groupBy(function ($signature) {
                        return $signature->created_at?->format('Y-m');
                    })->map(function ($monthSignatures) {
                        return [
                            'count' => $monthSignatures->count(),
                            'avg_rating' => round($monthSignatures->avg('rating'), 2),
                        ];
                    })->sortKeys(),
                    'common_feedback' => $engineerSignatures
                        ->pluck('rating_note')
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->take(5)
                        ->all(),
                ],
            ];
        })->values()->sortByDesc(function ($engineer) {
            return $engineer['metrics']['avg_rating'];
        })->values();

        // Branch satisfaction metrics
        $branchMetrics = $signatures->groupBy('ticketVisit.ticket.assigned_branch_id')->map(function ($branchSignatures) {
            $branch = $branchSignatures->first()->ticketVisit->ticket->assignedBranch;

            return [
                'branch_id' => $branch->id,
                'name' => $branch->name ?? 'Unknown',
                'metrics' => [
                    'total_ratings' => $branchSignatures->count(),
                    'avg_rating' => round($branchSignatures->avg('rating'), 2),
                    'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($branchSignatures) {
                        return [$rating => $branchSignatures->where('rating', $rating)->count()];
                    })->all(),
                    'trend' => $branchSignatures->groupBy(function ($signature) {
                        return $signature->created_at?->format('Y-m');
                    })->map(function ($monthSignatures) {
                        return [
                            'count' => $monthSignatures->count(),
                            'avg_rating' => round($monthSignatures->avg('rating'), 2),
                        ];
                    })->sortKeys(),
                    'common_feedback' => $branchSignatures
                        ->pluck('rating_note')
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->take(5)
                        ->all(),
                ],
            ];
        })->values()->sortByDesc(function ($branch) {
            return $branch['metrics']['avg_rating'];
        })->values();

        // Equipment type satisfaction metrics
        $equipmentMetrics = $signatures->groupBy('ticketVisit.ticket.productSerial.product_id')->map(function ($productSignatures) {
            $product = $productSignatures->first()->ticketVisit->ticket->productSerial->product;

            return [
                'product_id' => $product->id,
                'name' => $product->name ?? 'Unknown',
                'metrics' => [
                    'total_ratings' => $productSignatures->count(),
                    'avg_rating' => round($productSignatures->avg('rating'), 2),
                    'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($productSignatures) {
                        return [$rating => $productSignatures->where('rating', $rating)->count()];
                    })->all(),
                    'trend' => $productSignatures->groupBy(function ($signature) {
                        return $signature->created_at?->format('Y-m');
                    })->map(function ($monthSignatures) {
                        return [
                            'count' => $monthSignatures->count(),
                            'avg_rating' => round($monthSignatures->avg('rating'), 2),
                        ];
                    })->sortKeys(),
                    'common_feedback' => $productSignatures
                        ->pluck('rating_note')
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->take(5)
                        ->all(),
                ],
            ];
        })->values()->sortByDesc(function ($product) {
            return $product['metrics']['avg_rating'];
        })->values();

        return $this->apiResponse('success', null, null, [
            'overall' => $metrics,
            'by_customer' => $customerMetrics,
            'by_engineer' => $engineerMetrics,
            'by_branch' => $branchMetrics,
            'by_equipment' => $equipmentMetrics,
        ]);
    }
}
