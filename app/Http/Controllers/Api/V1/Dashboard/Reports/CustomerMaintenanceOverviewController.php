<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Exports\Reports\CustomerMaintenanceHistoryExport;
use App\Exports\Reports\OperationalReportExport;
use App\Http\Requests\V1\Dashboard\Reports\CustomerMaintenanceSummaryReportRequest;
use App\Models\Branch;
use App\Models\Organization;
use App\Services\V1\Reports\CustomerMaintenanceHistoryReportService;
use App\Services\V1\Reports\CustomerMaintenanceSummaryReportService;
use App\Support\BusinessTime;
use App\Trait\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Customer Maintenance Summary & Details.
 *
 * Two levels:
 *   1. A summary table over ALL client organizations — loads immediately, no
 *      customer selection required.
 *   2. A per-customer details export (device × visit × material), reached from
 *      the Download Details button on each summary row.
 *
 * Registered under `customer-maintenance-overview` because
 * `reports/customer-maintenance-summary` is already taken by the legacy
 * ReportsController endpoint, which has different (customers.id) semantics and
 * must keep working untouched.
 */
class CustomerMaintenanceOverviewController
{
    use ApiResponse;

    public function __construct(
        public CustomerMaintenanceSummaryReportService $summary,
        public CustomerMaintenanceHistoryReportService $details,
    ) {}

    // ------------------------------------------------------------------
    // Level 1 — summary over all customers
    // ------------------------------------------------------------------

    public function index(CustomerMaintenanceSummaryReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $filters = $request->filters();
        $organizations = $this->summary->summaryQuery($filters)
            ->paginate((int) $request->input('per_page', 15));

        $rows = $this->summaryRows($organizations->getCollection(), $filters, $organizations->firstItem() ?? 1);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تقرير صيانة العملاء وقطع الغيار بنجاح',
            data: [
                'data' => $rows,
                'current_page' => $organizations->currentPage(),
                'last_page' => $organizations->lastPage(),
                'per_page' => $organizations->perPage(),
                'total' => $organizations->total(),
                'stats' => ['total' => $organizations->total()],
            ],
            status: 200
        );
    }

    public function export(CustomerMaintenanceSummaryReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $filters = $request->filters();
        $organizations = $this->summary->summaryQuery($filters)->get();
        $rows = $this->summaryRows($organizations, $filters, 1);

        $cells = $rows->map(fn (array $row) => $this->summary->toCells($row));

        return Excel::download(
            new OperationalReportExport(CustomerMaintenanceSummaryReportService::headings(), $cells),
            'customer-maintenance-summary-'.date('Y-m-d-His').'.xlsx'
        );
    }

    /**
     * Branch names are resolved once per page, so a page of N customers costs
     * one extra query rather than N.
     *
     * @param  Collection<int, object>  $organizations
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function summaryRows(Collection $organizations, array $filters, int $startNumber): Collection
    {
        $branchNames = $this->summary->biolabBranchNames(
            $organizations->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $filters
        );

        return $organizations->values()->map(
            fn (object $organization, int $index) => $this->summary->transformSummaryRow(
                $organization,
                $branchNames,
                $startNumber + $index
            )
        );
    }

    // ------------------------------------------------------------------
    // Level 2 — per-customer details
    // ------------------------------------------------------------------

    public function details(CustomerMaintenanceSummaryReportRequest $request, Organization $organization): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $rows = $this->detailRows($request, $organization);
        $perPage = (int) $request->input('per_page', 15);
        $page = LengthAwarePaginator::resolveCurrentPage();

        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page
        );

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تفاصيل صيانة العميل بنجاح',
            data: [
                'data' => $paginator->items(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'stats' => ['total' => $paginator->total()],
            ],
            status: 200
        );
    }

    public function detailsExport(CustomerMaintenanceSummaryReportRequest $request, Organization $organization): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $filters = $request->detailFilters();
        $rows = $this->detailRows($request, $organization);
        $cells = $rows->map(fn (array $row) => $this->details->toCells($row));

        $export = new CustomerMaintenanceHistoryExport(
            CustomerMaintenanceHistoryReportService::headings(),
            $cells,
            $organization->name_en ?? $organization->name_ar ?? CustomerMaintenanceHistoryReportService::NA,
            $this->reportPeriod($filters),
            BusinessTime::now()->format('Y-m-d H:i'),
            str_starts_with(app()->getLocale(), 'ar'),
            $this->branchName($filters),
        );

        return Excel::download(
            $export,
            'customer-'.$organization->id.'-maintenance-details-'.date('Y-m-d-His').'.xlsx'
        );
    }

    /**
     * Details always come from the route organization, so a stray
     * customer_id/organization_id query param can never redirect the export at
     * a different customer.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function detailRows(CustomerMaintenanceSummaryReportRequest $request, Organization $organization): Collection
    {
        $filters = array_merge($request->detailFilters(), ['organization_id' => $organization->id]);

        return $this->details->buildRows($this->details->devicesQuery($filters)->get());
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $filters
     */
    private function branchName(array $filters): ?string
    {
        if (empty($filters['branch_id'])) {
            return null;
        }

        return Branch::find($filters['branch_id'])?->name;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function reportPeriod(array $filters): string
    {
        if (empty($filters['from_date']) && empty($filters['to_date'])) {
            return 'All time';
        }

        $from = ! empty($filters['from_date'])
            ? Carbon::parse($filters['from_date'])->toDateString()
            : CustomerMaintenanceHistoryReportService::NA;
        $to = ! empty($filters['to_date'])
            ? Carbon::parse($filters['to_date'])->toDateString()
            : CustomerMaintenanceHistoryReportService::NA;

        return $from.' - '.$to;
    }

    private function denyUnlessCan($request, string $permission): ?JsonResponse
    {
        if (! $request->user()->hasPermissionTo($permission)) {
            return $this->apiResponse(
                statusMessage: 'error',
                message: 'ليس لديك صلاحية لعرض التقارير',
                data: null,
                status: 403
            );
        }

        return null;
    }
}
