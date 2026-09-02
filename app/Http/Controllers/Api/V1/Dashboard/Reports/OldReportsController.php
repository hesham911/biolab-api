<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Enum\SalesOrderStatusEnum;
use App\Http\Resources\V1\SalesTickets\SalesParticipantResource;
use App\Models\Organization;
use App\Models\ReceivedByOption;
use App\Models\SalesOrder;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Support\BusinessTime;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Facades\Excel;

class OldReportsController
{
    use ApiResponse;

    public function TicketReport(Request $request)
    {

        $filters = $request->only([
            'status',
            'type',
            'priority',
            'date_from',
            'date_to',
            'per_page',
            'branch_id',
        ]);

        $tickets = Ticket::with([
            'customer.employee',
            'customer.organization',
            'productSerial.product',
            'assignedBranch',
            'clientRequestDetails',
            'visits.reportForm',
            'visits.signatures',
        ])->filter($filters)->paginate($filters['per_page'] ?? 15);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'retrieve organizations ',
            data: $tickets,
            status: 200
        );
    }

    public function salesTicketsReports(Request $request)
    {
        $filters = $request->only([
            'status',
            'type',
            'priority',
            'date_from',
            'date_to',
            'per_page',
        ]);
    }

    /**
     * Helper method to build the base query with all filters applied
     */
    private function buildVisitTicketsQuery(Request $request)
    {
        $filters = $request->only([
            'status',
            'type',
            'priority',
            'date_from',
            'date_to',
            'branch_id',
            'engineer_id',
            'customer_id',
            'organization_id',
            'received_by_ids',
            'product_id',
        ]);

        $query = TicketVisit::with([
            'engineer.employee',
            'ticket.customer.employee',
            'ticket.customer.organization',
            'ticket.productSerial.product',
            'ticket.assignedBranch',
            'reportForm',
        ]);

        // Apply filters
        if (! empty($filters['branch_id'])) {
            $query->whereHas('ticket', function ($q) use ($filters) {
                $q->where('assigned_branch_id', $filters['branch_id']);
            });
        }

        if (! empty($filters['engineer_id'])) {
            $query->where('engineer_id', $filters['engineer_id']);
        }

        // "Customer" in reports is the client organization (dashboard Customers
        // page = /dashboard/organizations). Accept customer_id (legacy) or
        // organization_id; both mean the client organization ID.
        $organizationId = $filters['organization_id'] ?? $filters['customer_id'] ?? null;
        if (! empty($organizationId)) {
            $query->whereHas('ticket.customer', function ($q) use ($organizationId) {
                $q->where('organization_id', $organizationId);
            });
        }

        // Filter by equipment (product)
        if (! empty($filters['product_id'])) {
            $query->whereHas('ticket.productSerial', function ($q) use ($filters) {
                $q->where('product_id', $filters['product_id']);
            });
        }

        // Handle status - can be single value or array
        $status = $request->input('status');
        if (! empty($status)) {
            if (is_array($status)) {
                $query->whereHas('ticket', function ($q) use ($status) {
                    $q->whereIn('status', $status);
                });
            } else {
                $query->whereHas('ticket', function ($q) use ($status) {
                    $q->where('status', $status);
                });
            }
        }

        if (! empty($filters['type'])) {
            $query->whereHas('ticket', function ($q) use ($filters) {
                $q->where('type', $filters['type']);
            });
        }

        if (! empty($filters['priority'])) {
            $query->whereHas('ticket', function ($q) use ($filters) {
                $q->where('priority', $filters['priority']);
            });
        }

        // Handle received_by filter - array of IDs
        $receivedByIds = $request->input('received_by_ids');

        // Ensure it's an array (handle both array and comma-separated string)
        if (! empty($receivedByIds)) {
            if (is_string($receivedByIds)) {
                $receivedByIds = explode(',', $receivedByIds);
            }

            if (is_array($receivedByIds) && count($receivedByIds) > 0) {
                // Filter out empty values and convert to integers
                $receivedByIds = array_filter(array_map('intval', $receivedByIds));

                if (count($receivedByIds) > 0) {
                    $query->whereHas('reportForm', function ($q) use ($receivedByIds) {
                        $q->where(function ($subQ) use ($receivedByIds) {
                            foreach ($receivedByIds as $id) {
                                $subQ->orWhereJsonContains('received_by', $id);
                            }
                        });
                    });
                }
            }
        }

        // Apply date filters - if no date filters provided, default to last month
        if (empty($filters['date_from']) && empty($filters['date_to'])) {
            // Default to last month
            $dateFrom = BusinessTime::now()->startOfMonth()->toDateString();
            $dateTo = BusinessTime::now()->endOfMonth()->toDateString();
        } else {
            $dateFrom = $filters['date_from'] ?? null;
            $dateTo = $filters['date_to'] ?? null;
        }

        if (! empty($dateFrom)) {
            $query->where(function ($q) use ($dateFrom) {
                $q->where(function ($subQ) use ($dateFrom) {
                    $subQ->where('is_final', true)
                        ->whereBusinessDateFrom('ended_at', $dateFrom);
                })->orWhere(function ($subQ) use ($dateFrom) {
                    $subQ->where('is_final', false)
                        ->whereBusinessDateFrom('started_at', $dateFrom);
                })->orWhere(function ($subQ) use ($dateFrom) {
                    $subQ->whereBusinessDateFrom('created_at', $dateFrom);
                });
            });
        }

        if (! empty($dateTo)) {
            $query->where(function ($q) use ($dateTo) {
                $q->where(function ($subQ) use ($dateTo) {
                    $subQ->where('is_final', true)
                        ->whereBusinessDateTo('ended_at', $dateTo);
                })->orWhere(function ($subQ) use ($dateTo) {
                    $subQ->where('is_final', false)
                        ->whereBusinessDateTo('started_at', $dateTo);
                })->orWhere(function ($subQ) use ($dateTo) {
                    $subQ->whereBusinessDateTo('created_at', $dateTo);
                });
            });
        }

        return $query;
    }

    /**
     * Helper method to transform a visit to the required format
     */
    public function transformVisit($visit, $includeReceivedByLabels = false)
    {
        $ticket = $visit->ticket;
        $reportForm = $visit->reportForm;
        $pdfMedia = $visit->getFirstMedia('report_pdf');

        $receivedBy = $reportForm?->received_by ?? null;
        $receivedByOptions = [];
        $receivedByDisplay = null;

        // Always load option labels for listing (without changing legacy 'received_by' shape)
        if ($receivedBy && is_array($receivedBy)) {
            $opts = ReceivedByOption::whereIn('id', $receivedBy)->get(['id', 'options_en', 'options_ar']);
            $receivedByOptions = $opts->map(function ($opt) {
                return [
                    'id' => $opt->id,
                    'name_ar' => $opt->options_ar ?? $opt->options_en ?? null,
                    'name_en' => $opt->options_en ?? $opt->options_ar ?? null,
                ];
            })->values()->toArray();
            // Prefer Arabic names for display if available
            $receivedByDisplay = collect($receivedByOptions)->pluck('name_ar')->filter()->implode(', ');
        }

        // If requested, convert received_by IDs to labels for export
        if ($includeReceivedByLabels && $receivedBy && is_array($receivedBy)) {
            $options = ReceivedByOption::whereIn('id', $receivedBy)->get();
            $receivedBy = $options->pluck('options')->join(', ');
        }

        return [
            'id' => $visit->id,
            'ticket_id' => $ticket->id,
            'serial_number' => $visit->visit_no,
            'engineer' => $visit->engineer ? [
                'id' => $visit->engineer->id,
                'name' => $visit->engineer->employee->name ?? null,
            ] : null,
            'customer' => $ticket->customer ? [
                'id' => $ticket->customer->organization->id ?? $ticket->customer->id,
                'name' => $ticket->customer->organization_name ?? null,
                'organization' => $ticket->customer->organization_name ?? null,
            ] : null,
            'product' => $ticket->productSerial && $ticket->productSerial->product ? [
                'id' => $ticket->productSerial->product->id,
                'name' => $ticket->productSerial->product->name ?? null,
                'model' => $ticket->productSerial->product->model ?? null,
                'serial_number' => $ticket->productSerial->serial_number ?? null,
            ] : null,
            'status' => $ticket->status?->value ?? $ticket->status,
            'priority' => $ticket->priority?->value ?? $ticket->priority,
            'report_pdf' => $pdfMedia ? [
                'id' => $pdfMedia->id,
                'url' => $pdfMedia->getUrl(),
                'file_name' => $pdfMedia->file_name,
                'size' => $pdfMedia->size,
            ] : null,
            'branch' => $ticket->assignedBranch ? [
                'id' => $ticket->assignedBranch->id,
                'name' => $ticket->assignedBranch->name ?? null,
            ] : null,
            'type' => $ticket->type?->value ?? $ticket->type,
            // Legacy raw IDs (kept for backward compatibility)
            'received_by' => $receivedBy,
            // New enriched fields for UI
            'received_by_ids' => is_array($receivedBy) ? $receivedBy : [],
            'received_by_options' => $receivedByOptions,
            'received_by_display' => $receivedByDisplay,
            'job_completed' => $reportForm?->job_completed ?? null,
            'alarm_code' => $reportForm?->alarm_code ?? null,
            'alarm_description' => $reportForm?->alarm_description ?? null,
            'created_at' => $visit->created_at?->toISOString(),
            'started_at' => $visit->started_at?->toISOString(),
            'ended_at' => $visit->ended_at?->toISOString(),
        ];
    }

    public function VisitTicketsReport(Request $request): JsonResponse
    {
        // Check permission
        if (! $request->user()->hasPermissionTo('report-show')) {
            return $this->apiResponse(
                statusMessage: 'error',
                message: 'ليس لديك صلاحية لعرض تقارير الصيانة',
                data: null,
                status: 403
            );
        }

        $query = $this->buildVisitTicketsQuery($request);

        // Get stats (without pagination)
        $statsQuery = clone $query;
        $totalVisits = $statsQuery->count();

        // Count completed visits (where ticket status is 'complete' OR job_completed is true)
        $completedQuery = clone $query;
        $completedCount = $completedQuery->where(function ($q) {
            $q->whereHas('ticket', function ($subQ) {
                $subQ->where('status', 'complete');
            })->orWhereHas('reportForm', function ($subQ) {
                $subQ->where('job_completed', true);
            });
        })->count();

        $stats = [
            'total_visits' => $totalVisits,
            'completed_count' => $completedCount,
        ];

        // Paginate
        $perPage = $request->input('per_page', 15);
        $visits = $query->orderBy('created_at', 'desc')
            ->paginate($perPage);

        // Transform data to match the required format
        $transformedData = $visits->getCollection()->map(function ($visit) {
            return $this->transformVisit($visit);
        });

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تقرير الزيارات بنجاح',
            data: [
                'data' => $transformedData,
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'per_page' => $visits->perPage(),
                'total' => $visits->total(),
                'stats' => $stats,
            ],
            status: 200
        );
    }

    /**
     * Export Visit Tickets Report to Excel
     */
    public function exportVisitTicketsReport(Request $request)
    {
        // Check permission
        if (! $request->user()->hasPermissionTo('download-report')) {
            return response()->json([
                'statusMessage' => 'error',
                'message' => 'ليس لديك صلاحية لتحميل التقارير',
                'data' => null,
            ], 403);
        }

        $query = $this->buildVisitTicketsQuery($request);

        // Get all visits (no pagination for export)
        $visits = $query->orderBy('created_at', 'desc')->get();

        $export = new class($visits, $this) implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
        {
            private $visits;

            private $controller;

            public function __construct($visits, $controller)
            {
                $this->visits = $visits;
                $this->controller = $controller;
            }

            public function collection()
            {
                return $this->visits;
            }

            public function headings(): array
            {
                return [
                    'الرقم التسلسلي',
                    'المهندس',
                    'العميل',
                    'المنتج',
                    'الموديل',
                    'الرقم التسلسلي للمنتج',
                    'الحالة',
                    'الأولوية',
                    'الفرع',
                    'النوع',
                    'تم الاستلام بواسطة',
                    'اكتمال العمل',
                    'رمز التنبيه',
                    'وصف التنبيه',
                    'رابط PDF',
                    'تاريخ الإنشاء',
                    'تاريخ البدء',
                    'تاريخ الانتهاء',
                ];
            }

            public function map($visit): array
            {
                $transformed = $this->controller->transformVisit($visit, true);

                return [
                    $transformed['serial_number'] ?? '',
                    $transformed['engineer']['name'] ?? '',
                    $transformed['customer']['name'] ?? '',
                    $transformed['product']['name'] ?? '',
                    $transformed['product']['model'] ?? '',
                    $transformed['product']['serial_number'] ?? '',
                    $transformed['status'] ?? '',
                    $transformed['priority'] ?? '',
                    $transformed['branch']['name'] ?? '',
                    $transformed['type'] ?? '',
                    is_string($transformed['received_by']) ? $transformed['received_by'] : (is_array($transformed['received_by']) ? count($transformed['received_by']).' items' : ''),
                    $transformed['job_completed'] ? 'نعم' : 'لا',
                    $transformed['alarm_code'] ?? '',
                    $transformed['alarm_description'] ?? '',
                    $transformed['report_pdf']['url'] ?? '',
                    BusinessTime::display($transformed['created_at'] ?? null)?->format('Y-m-d H:i') ?? '',
                    BusinessTime::display($transformed['started_at'] ?? null)?->format('Y-m-d H:i') ?? '',
                    BusinessTime::display($transformed['ended_at'] ?? null)?->format('Y-m-d H:i') ?? '',
                ];
            }
        };

        $fileName = 'visit-tickets-report-'.date('Y-m-d-His').'.xlsx';

        return Excel::download($export, $fileName);
    }

    public function organizations(): JsonResponse
    {
        $Organizations = Organization::query()->get(['id', 'name']);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'retrieve organizations ',
            data: $Organizations,
            status: 200

        );
    }

    /**
     * Build Sales Orders query with all supported filters and relations.
     */
    private function buildSalesOrdersQuery(Request $request)
    {
        $filters = $request->only([
            'seller_id',
            'stocker_id',
            'exhibition_id',
            'delivery_id',
            'customer_id',
            'organization_id',
            'branch_id',
            'status',
            'product_id',
            'product_serial_id',
            'date_from',
            'date_to',
        ]);

        $query = SalesOrder::query()
            ->withParticipants()
            ->with([
                'customer.organization',
                'items.product',
                'items.productSerial',
            ]);

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }
        // "Customer" = client organization; filter sales orders by the
        // organization that owns the order's customer contact.
        $organizationId = $filters['organization_id'] ?? $filters['customer_id'] ?? null;
        if (! empty($organizationId)) {
            $query->whereHas('customer', function ($q) use ($organizationId) {
                $q->where('organization_id', $organizationId);
            });
        }
        if (! empty($filters['seller_id'])) {
            $query->where('seller_id', $filters['seller_id']);
        }
        if (! empty($filters['stocker_id'])) {
            $query->where('stocker_id', $filters['stocker_id']);
        }
        if (! empty($filters['exhibition_id'])) {
            $query->where('exhibition_id', $filters['exhibition_id']);
        }
        if (! empty($filters['delivery_id'])) {
            $query->where('delivery_id', $filters['delivery_id']);
        }

        // Handle status - can be single value or array
        $status = $request->input('status');
        if (! empty($status)) {
            if (is_array($status)) {
                $query->whereIn('status', $status);
            } else {
                $query->where('status', $status);
            }
        }

        // Product filters via items relation
        if (! empty($filters['product_id'])) {
            $query->whereHas('items', function ($q) use ($filters) {
                $q->where('product_id', $filters['product_id']);
            });
        }
        if (! empty($filters['product_serial_id'])) {
            $query->whereHas('items', function ($q) use ($filters) {
                $q->where('product_serial_id', $filters['product_serial_id']);
            });
        }

        // Apply date filters - default to last month if none provided
        if (empty($filters['date_from']) && empty($filters['date_to'])) {
            $dateFrom = BusinessTime::now()->startOfMonth()->toDateString();
            $dateTo = BusinessTime::now()->endOfMonth()->toDateString();
        } else {
            $dateFrom = $filters['date_from'] ?? null;
            $dateTo = $filters['date_to'] ?? null;
        }

        if (! empty($dateFrom)) {
            $query->whereBusinessDateFrom('created_at', $dateFrom);
        }
        if (! empty($dateTo)) {
            $query->whereBusinessDateTo('created_at', $dateTo);
        }

        return $query;
    }

    /**
     * Transform SalesOrder to the required report row shape (without row_number).
     */
    private function transformOrder(SalesOrder $order): array
    {
        return [
            // Flat name strings are consumed directly by the dashboard report
            // tables (SalesOrdersReport.vue) - do not change these to objects.
            'seller' => $order->seller?->employee?->name ?? null,
            'customer_organization' => $order->customer?->organization_name ?? null,
            'branch' => $order->branch?->name ?? null,
            'stocker' => $order->stocker?->employee?->name ?? null,
            'exhibition' => $order->exhibition?->employee?->name ?? null,
            'delivery' => $order->delivery?->employee?->name ?? null,
            'status' => $order->status?->value ?? $order->status,
            'created_at' => $order->created_at?->toISOString(),
            // Normalized participant data added under a separate key so the
            // existing string fields keep their contract.
            'creator' => $this->participantPayload($order->resolveCreator()),
            'current_assignee' => $this->participantPayload($order->resolveCurrentAssignee()),
            'participants' => array_map(
                fn (array $descriptor) => $this->participantPayload($descriptor),
                $order->resolveParticipants()
            ),
        ];
    }

    /**
     * @param  array{model: \Illuminate\Database\Eloquent\Model, type: string, role: string, stage: ?string, participated_at: mixed}|null  $descriptor
     * @return array<string, mixed>|null
     */
    private function participantPayload(?array $descriptor): ?array
    {
        if (! $descriptor) {
            return null;
        }

        return [
            'id' => $descriptor['model']->getKey(),
            'name' => SalesParticipantResource::resolveName($descriptor['model']),
            'type' => $descriptor['type'],
            'role' => $descriptor['role'],
            'stage' => $descriptor['stage'] ?? null,
            'participated_at' => optional($descriptor['participated_at'] ?? null)?->toIso8601String(),
        ];
    }

    /**
     * Sales Orders report (paginated) with stats and row numbering.
     */
    public function salesOrdersReport(Request $request): JsonResponse
    {
        // Check permission
        if (! $request->user()->hasPermissionTo('report-show-sales')) {
            return $this->apiResponse(
                statusMessage: 'error',
                message: 'ليس لديك صلاحية لعرض تقارير المبيعات',
                data: null,
                status: 403
            );
        }

        $query = $this->buildSalesOrdersQuery($request);

        // Stats (without pagination)
        $statsQuery = clone $query;
        $totalOrders = $statsQuery->count();

        $deliveredCount = (clone $query)
            ->where('status', SalesOrderStatusEnum::DELIVERED->value)
            ->count();

        $stats = [
            'total_orders' => $totalOrders,
            'delivered_count' => $deliveredCount,
        ];

        // Paginate
        $perPage = (int) $request->input('per_page', 15);
        $orders = $query->orderBy('created_at', 'desc')->paginate($perPage);

        // Transform with row numbers
        $offset = ($orders->currentPage() - 1) * $orders->perPage();
        $transformed = $orders->getCollection()->values()->map(function ($order, $idx) use ($offset) {
            $row = $this->transformOrder($order);
            $row['row_number'] = $offset + $idx + 1;

            return $row;
        });

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تقرير طلبات المبيعات بنجاح',
            data: [
                'data' => $transformed,
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'stats' => $stats,
            ],
            status: 200
        );
    }

    /**
     * Export Sales Orders report to Excel respecting filters.
     */
    public function exportSalesOrdersReport(Request $request)
    {
        // Check permission
        if (! $request->user()->hasPermissionTo('download-report')) {
            return response()->json([
                'statusMessage' => 'error',
                'message' => 'ليس لديك صلاحية لتحميل التقارير',
                'data' => null,
            ], 403);
        }

        $query = $this->buildSalesOrdersQuery($request);
        $orders = $query->orderBy('created_at', 'desc')->get();

        $export = new class($orders, $this) implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
        {
            private $orders;

            private $controller;

            private int $rowCounter = 0;

            public function __construct($orders, $controller)
            {
                $this->orders = $orders;
                $this->controller = $controller;
            }

            public function collection()
            {
                return $this->orders;
            }

            public function headings(): array
            {
                return [
                    'الرقم التسلسلي',
                    'Seller',
                    'Customer Organization',
                    'Branch',
                    'Stocker',
                    'Exhibition',
                    'Delivery',
                    'Status',
                    'تاريخ الإنشاء',
                ];
            }

            public function map($order): array
            {
                $this->rowCounter++;
                $row = $this->controller->transformOrder($order);

                return [
                    $this->rowCounter,
                    $row['seller'] ?? '',
                    $row['customer_organization'] ?? '',
                    $row['branch'] ?? '',
                    $row['stocker'] ?? '',
                    $row['exhibition'] ?? '',
                    $row['delivery'] ?? '',
                    $row['status'] ?? '',
                    BusinessTime::display($row['created_at'] ?? null)?->format('Y-m-d H:i') ?? '',
                ];
            }
        };

        $fileName = 'sales-orders-report-'.date('Y-m-d-His').'.xlsx';

        return Excel::download($export, $fileName);
    }
}
