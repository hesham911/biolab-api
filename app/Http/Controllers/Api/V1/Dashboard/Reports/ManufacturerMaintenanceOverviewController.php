<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Exports\Reports\OperationalReportExport;
use App\Http\Requests\V1\Dashboard\Reports\ManufacturerMaintenanceSummaryReportRequest;
use App\Models\Manufacturer;
use App\Services\V1\Reports\ManufacturerMaintenanceSummaryReportService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Manufacturer Maintenance Summary & Details.
 *
 * Two levels:
 *   1. A summary table over every manufacturer with maintenance activity —
 *      loads immediately, no manufacturer selection required.
 *   2. A per-manufacturer details export (one row per maintenance operation),
 *      reached from the Download Details button on each summary row.
 */
class ManufacturerMaintenanceOverviewController
{
    use ApiResponse;

    public function __construct(
        public ManufacturerMaintenanceSummaryReportService $report,
    ) {}

    /**
     * Report-safe manufacturer options for the filter dropdown. The management
     * endpoint (/dashboard/manufacturers) requires `manufacturer-show`; this
     * one is reachable with `report-show` alone, mirroring
     * OperationalReportsController::filterOptionsBranches.
     */
    public function filterOptionsManufacturers(ManufacturerMaintenanceSummaryReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $arabic = str_starts_with(app()->getLocale(), 'ar');

        $manufacturers = Manufacturer::query()
            ->select('id', 'name_en', 'name_ar')
            ->orderBy('id')
            ->get()
            ->map(fn (Manufacturer $manufacturer): array => [
                'id' => $manufacturer->id,
                'name' => $arabic
                    ? ($manufacturer->name_ar ?: $manufacturer->name_en)
                    : ($manufacturer->name_en ?: $manufacturer->name_ar),
                // Kept so the shared SearchSelect can label options itself.
                'name_en' => $manufacturer->name_en,
                'name_ar' => $manufacturer->name_ar,
            ]);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع الجهات المصنعة بنجاح',
            data: $manufacturers,
            status: 200
        );
    }

    // ------------------------------------------------------------------
    // Level 1 — summary over all manufacturers
    // ------------------------------------------------------------------

    public function index(ManufacturerMaintenanceSummaryReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $manufacturers = $this->report->summaryQuery($request->filters())
            ->paginate((int) $request->input('per_page', 15));

        $startNumber = $manufacturers->firstItem() ?? 1;

        $rows = $manufacturers->getCollection()->values()->map(
            fn (object $manufacturer, int $index) => $this->report->transformSummaryRow(
                $manufacturer,
                $startNumber + $index
            )
        );

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تقرير الصيانات حسب الجهة المصنعة بنجاح',
            data: [
                'data' => $rows,
                'current_page' => $manufacturers->currentPage(),
                'last_page' => $manufacturers->lastPage(),
                'per_page' => $manufacturers->perPage(),
                'total' => $manufacturers->total(),
                'stats' => ['total' => $manufacturers->total()],
            ],
            status: 200
        );
    }

    public function export(ManufacturerMaintenanceSummaryReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $rows = $this->report->summaryQuery($request->filters())->get()->values()->map(
            fn (object $manufacturer, int $index) => $this->report->transformSummaryRow($manufacturer, $index + 1)
        );

        $cells = $rows->map(fn (array $row) => $this->report->toCells($row));

        return Excel::download(
            new OperationalReportExport(ManufacturerMaintenanceSummaryReportService::headings(), $cells),
            'manufacturer-maintenance-summary-'.date('Y-m-d-His').'.xlsx'
        );
    }

    // ------------------------------------------------------------------
    // Level 2 — per-manufacturer details
    // ------------------------------------------------------------------

    public function detailsExport(
        ManufacturerMaintenanceSummaryReportRequest $request,
        Manufacturer $manufacturer
    ): BinaryFileResponse|JsonResponse {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        // The manufacturer comes from the route, so a stray manufacturer_id
        // query param can never redirect the export at a different one.
        $forms = $this->report->detailsQuery($manufacturer->id, $request->detailFilters())->get();
        $cells = $this->report->buildDetailRows($forms)
            ->map(fn (array $row) => $this->report->toDetailCells($row));

        return Excel::download(
            new OperationalReportExport(
                ManufacturerMaintenanceSummaryReportService::detailHeadings(),
                $cells
            ),
            'manufacturer-'.$manufacturer->id.'-maintenance-details-'.date('Y-m-d-His').'.xlsx'
        );
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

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
