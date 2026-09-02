<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Exceptions\ReportCategoryNotConfiguredException;
use App\Exports\Reports\OperationalReportExport;
use App\Http\Requests\V1\Dashboard\Reports\OperationalReportRequest;
use App\Models\Branch;
use App\Models\Engineer;
use App\Services\V1\Reports\ReportQueryService;
use App\Support\BusinessTime;
use App\Trait\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Operational reports module (11 reports). All business rules live in
 * ReportQueryService; JSON endpoints and Excel exports share the same
 * builders and row transformers.
 */
class OperationalReportsController
{
    use ApiResponse;

    private const VISIT_HEADINGS = ['Date', 'Customer', 'Organization', 'Device', 'Serial No.', 'Engineer', 'Branch', 'Work Completion'];

    public function __construct(public ReportQueryService $reports) {}

    // ------------------------------------------------------------------
    // Reports 1–6, 8: REPORT_FORM / VISIT grain
    // ------------------------------------------------------------------

    public function emergency(OperationalReportRequest $request): JsonResponse
    {
        return $this->categoryReport($request, ReceivedByCategoryEnum::EmergencyCall);
    }

    public function emergencyExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        return $this->categoryReportExport($request, ReceivedByCategoryEnum::EmergencyCall, 'emergency-call-report');
    }

    public function visitforque(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        return $this->paginatedVisitResponse($this->reports->visitforqueQuery($request->filters()), $request);
    }

    public function visitforqueExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        return $this->visitExport($this->reports->visitforqueQuery($request->filters()), 'visitforque-report');
    }

    public function installation(OperationalReportRequest $request): JsonResponse
    {
        return $this->categoryReport($request, ReceivedByCategoryEnum::Installation);
    }

    public function installationExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        return $this->categoryReportExport($request, ReceivedByCategoryEnum::Installation, 'installation-report', durationHeading: 'Installation Duration');
    }

    public function ppm(OperationalReportRequest $request): JsonResponse
    {
        return $this->categoryReport($request, ReceivedByCategoryEnum::Ppm, withKitMaintenance: true);
    }

    public function ppmExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        try {
            $query = $this->reports->categoryVisitQuery(ReceivedByCategoryEnum::Ppm, $request->filters());
        } catch (ReportCategoryNotConfiguredException $e) {
            return $this->categoryNotConfigured($e);
        }

        $rows = $query->get()->map(function ($visit) {
            $row = $this->reports->transformVisitRow($visit, withKitMaintenance: true);
            $cells = $this->flattenVisitRow($row);
            $cells[] = $this->kitMaintenanceCell($row['kit_maintenance']);
            $cells[] = $row['duration'] ?? '';

            return $cells;
        });

        $headings = [...self::VISIT_HEADINGS, 'Kit Maintenance', 'Maintenance Duration'];

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName('ppm-report'));
    }

    public function workshop(OperationalReportRequest $request): JsonResponse
    {
        return $this->categoryReport($request, ReceivedByCategoryEnum::Workshop);
    }

    public function workshopExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        return $this->categoryReportExport($request, ReceivedByCategoryEnum::Workshop, 'workshop-report');
    }

    public function bycall(OperationalReportRequest $request): JsonResponse
    {
        return $this->categoryReport($request, ReceivedByCategoryEnum::OnCall);
    }

    public function bycallExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        return $this->categoryReportExport($request, ReceivedByCategoryEnum::OnCall, 'bycall-report');
    }

    public function accomplishedLessLabor(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        return $this->paginatedVisitResponse($this->reports->accomplishedWorkQuery($request->filters()), $request);
    }

    public function accomplishedLessLaborExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $rows = $this->reports->accomplishedWorkQuery($request->filters())->get()->map(function ($visit) {
            $row = $this->reports->transformVisitRow($visit);

            return [
                $this->dateCell($row['date']),
                $row['customer']['name'] ?? '',
                $row['customer']['organization'] ?? '',
                $row['device'] ?? '',
                $row['serial_no'] ?? '',
                $row['engineer']['name'] ?? '',
                $row['branch']['name'] ?? '',
                $row['duration_minutes'],
                $row['duration'] ?? '',
            ];
        });

        $headings = ['Date', 'Customer', 'Organization', 'Device', 'Serial No.', 'Engineer', 'Branch', 'Duration (minutes)', 'Maintenance Duration'];

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName('accomplished-less-labor-report'));
    }

    // ------------------------------------------------------------------
    // Report 7: Labor Hours (ENGINEER × BRANCH aggregate)
    // ------------------------------------------------------------------

    public function laborHours(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        ['rows' => $rows, 'from' => $from, 'to' => $to] = $this->laborHoursRows($request);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تقرير ساعات العمل بنجاح',
            data: [
                'from_date' => BusinessTime::display($from)->toDateString(),
                'to_date' => BusinessTime::display($to)->toDateString(),
                'data' => $rows,
            ],
            status: 200
        );
    }

    public function laborHoursExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        ['rows' => $rows] = $this->laborHoursRows($request);

        $cells = $rows->map(fn (array $row) => [
            $row['from_date'],
            $row['to_date'],
            $row['branch']['name'] ?? '',
            $row['engineer']['name'] ?? '',
            $row['total_minutes'],
            $row['total_working_hours'],
        ]);

        $headings = ['From Date', 'To Date', 'Branch', 'Engineer', 'Total Minutes', 'Total Working Hours'];

        return Excel::download(new OperationalReportExport($headings, $cells), $this->fileName('labor-hours-report'));
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, from: \Carbon\Carbon, to: \Carbon\Carbon}
     */
    private function laborHoursRows(OperationalReportRequest $request): array
    {
        ['query' => $query, 'from' => $from, 'to' => $to] = $this->reports->laborHoursQuery($request->filters());

        $aggregates = $query->get();

        $engineers = Engineer::with('employee')
            ->whereIn('id', $aggregates->pluck('engineer_id')->filter())
            ->get()->keyBy('id')->all();
        $branches = Branch::whereIn('id', $aggregates->pluck('assigned_branch_id')->filter())
            ->get()->keyBy('id')->all();

        $rows = $aggregates->map(
            fn ($aggregate) => $this->reports->transformLaborHoursRow($aggregate, $engineers, $branches, $from, $to)
        );

        return ['rows' => $rows, 'from' => $from, 'to' => $to];
    }

    // ------------------------------------------------------------------
    // Report 9: Unaccomplished / Pending (REPORT_FORM grain)
    // ------------------------------------------------------------------

    public function unaccomplished(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $forms = $this->reports->unaccomplishedQuery($request->filters())
            ->paginate((int) $request->input('per_page', 15));

        $rows = $forms->getCollection()->map(fn ($form) => $this->reports->transformUnaccomplishedRow($form));

        return $this->paginatedResponse($rows, $forms, 'تم استرجاع تقرير الأعمال غير المنجزة بنجاح');
    }

    public function unaccomplishedExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $rows = $this->reports->unaccomplishedQuery($request->filters())->get()->map(function ($form) {
            $row = $this->reports->transformUnaccomplishedRow($form);

            return [
                $this->dateCell($row['date']),
                $row['customer']['name'] ?? '',
                $row['customer']['organization'] ?? '',
                $row['device'] ?? '',
                $row['serial_no'] ?? '',
                $row['engineer']['name'] ?? '',
                $row['branch']['name'] ?? '',
                $row['reason'],
            ];
        });

        $headings = ['Date', 'Customer', 'Organization', 'Device', 'Serial No.', 'Engineer', 'Branch', 'Reason'];

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName('unaccomplished-report'));
    }

    // ------------------------------------------------------------------
    // Report 10: Customer Devices (PRODUCT_SERIAL grain)
    // ------------------------------------------------------------------

    public function customerDevices(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $serials = $this->reports->customerDevicesQuery($request->filters())
            ->paginate((int) $request->input('per_page', 15));

        $rows = $serials->getCollection()->map(fn ($serial) => $this->reports->transformCustomerDeviceRow($serial));

        return $this->paginatedResponse($rows, $serials, 'تم استرجاع تقرير أجهزة العملاء بنجاح');
    }

    public function customerDevicesExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $rows = $this->reports->customerDevicesQuery($request->filters())->get()->map(function ($serial) {
            $row = $this->reports->transformCustomerDeviceRow($serial);

            return [
                $row['customer']['name'] ?? '',
                $row['device'] ?? '',
                $row['serial_no'] ?? '',
                $row['model'] ?? '',
                $row['manufacturer'] ?? '',
                $row['installation_date'],
            ];
        });

        $headings = ['Customer', 'Device', 'Serial No.', 'Model', 'Manufacturer', 'Installation Date'];

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName('customer-devices-report'));
    }

    // ------------------------------------------------------------------
    // Report 11: Customers Data (BRANCH aggregate + branch export)
    // ------------------------------------------------------------------

    public function customersData(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $rows = $this->reports->customersDataQuery($request->filters())->get()
            ->map(fn ($branch) => $this->reports->transformCustomersDataRow($branch));

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع تقرير بيانات العملاء بنجاح',
            data: ['data' => $rows],
            status: 200
        );
    }

    public function customersDataExport(OperationalReportRequest $request): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        $rows = $this->reports->customersDataQuery($request->filters())->get()->map(function ($branch) {
            $row = $this->reports->transformCustomersDataRow($branch);

            return [$row['branch_id'], $row['branch_name'], $row['customers_count']];
        });

        $headings = ['Branch ID', 'Branch', 'Number of Customers'];

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName('customers-data-report'));
    }

    public function customersDataBranchExport(OperationalReportRequest $request, Branch $branch): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        if (! Branch::query()->vendor()->whereKey($branch->id)->exists()) {
            return $this->apiResponse(
                statusMessage: 'error',
                message: 'الفرع المحدد ليس فرعاً تابعاً لبايولاب',
                data: null,
                status: 422
            );
        }

        $rows = $this->reports->branchCustomersQuery($branch)->get()->map(function ($organization) {
            $row = $this->reports->transformBranchOrganizationRow($organization);

            return [
                $row['organization_id'],
                $row['name_en'] ?? '',
                $row['name_ar'] ?? '',
                $row['type'] ?? '',
                $row['is_active'] ? 'Active' : 'Inactive',
                $row['created_at'] ?? '',
            ];
        });

        $headings = ['Organization ID', 'Name (EN)', 'Name (AR)', 'Type', 'Status', 'Registered At'];

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName('branch-'.$branch->id.'-customers'));
    }

    // ------------------------------------------------------------------
    // Filter options
    // ------------------------------------------------------------------

    /**
     * Report-safe branch options for the operational report filter panel.
     *
     * The management endpoint (GET /dashboard/branches) requires `branch-show`,
     * which a reports-only user does not have — their branch dropdown would
     * silently come back empty. This endpoint exposes the same BioLab/vendor
     * branches under `report-show`, unpaginated, with only the fields the
     * filter needs.
     */
    public function filterOptionsBranches(OperationalReportRequest $request): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        $branches = Branch::query()
            ->vendor()
            ->select('id', 'name_en', 'name_ar')
            ->orderBy('id')
            ->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'تم استرجاع الفروع بنجاح',
            data: $branches,
            status: 200
        );
    }

    // ------------------------------------------------------------------
    // Shared helpers
    // ------------------------------------------------------------------

    private function categoryReport(OperationalReportRequest $request, ReceivedByCategoryEnum $category, bool $withKitMaintenance = false): JsonResponse
    {
        if ($denied = $this->denyUnlessCan($request, 'report-show')) {
            return $denied;
        }

        try {
            $query = $this->reports->categoryVisitQuery($category, $request->filters());
        } catch (ReportCategoryNotConfiguredException $e) {
            return $this->categoryNotConfigured($e);
        }

        return $this->paginatedVisitResponse($query, $request, $withKitMaintenance);
    }

    private function categoryReportExport(
        OperationalReportRequest $request,
        ReceivedByCategoryEnum $category,
        string $fileName,
        bool $withDuration = true,
        string $durationHeading = 'Maintenance Duration',
    ): BinaryFileResponse|JsonResponse {
        if ($denied = $this->denyUnlessCan($request, 'download-report')) {
            return $denied;
        }

        try {
            $query = $this->reports->categoryVisitQuery($category, $request->filters());
        } catch (ReportCategoryNotConfiguredException $e) {
            return $this->categoryNotConfigured($e);
        }

        return $this->visitExport($query, $fileName, $withDuration, $durationHeading);
    }

    private function visitExport(Builder $query, string $fileName, bool $withDuration = true, string $durationHeading = 'Maintenance Duration'): BinaryFileResponse
    {
        $rows = $query->get()->map(function ($visit) use ($withDuration) {
            $row = $this->reports->transformVisitRow($visit);
            $cells = $this->flattenVisitRow($row);
            if ($withDuration) {
                $cells[] = $row['duration'] ?? '';
            }

            return $cells;
        });

        $headings = self::VISIT_HEADINGS;
        if ($withDuration) {
            $headings[] = $durationHeading;
        }

        return Excel::download(new OperationalReportExport($headings, $rows), $this->fileName($fileName));
    }

    private function paginatedVisitResponse(Builder $query, OperationalReportRequest $request, bool $withKitMaintenance = false): JsonResponse
    {
        $visits = $query->paginate((int) $request->input('per_page', 15));

        $rows = $visits->getCollection()->map(
            fn ($visit) => $this->reports->transformVisitRow($visit, $withKitMaintenance)
        );

        $completedCount = $rows->where('job_completed', true)->count();

        return $this->paginatedResponse($rows, $visits, 'تم استرجاع التقرير بنجاح', [
            'completed_on_page' => $completedCount,
        ]);
    }

    private function paginatedResponse(Collection $rows, $paginator, string $message, array $stats = []): JsonResponse
    {
        return $this->apiResponse(
            statusMessage: 'success',
            message: $message,
            data: [
                'data' => $rows,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'stats' => array_merge(['total' => $paginator->total()], $stats),
            ],
            status: 200
        );
    }

    /**
     * @return array<int, mixed>
     */
    private function flattenVisitRow(array $row): array
    {
        return [
            $this->dateCell($row['date']),
            $row['customer']['name'] ?? '',
            $row['customer']['organization'] ?? '',
            $row['device'] ?? '',
            $row['serial_no'] ?? '',
            $row['engineer']['name'] ?? '',
            $row['branch']['name'] ?? '',
            $row['job_completed'] ? 'Completed' : 'Not Completed',
        ];
    }

    /**
     * One readable line per canonical material, preserving part_no,
     * manufacturing_no, description, and qty.
     *
     * @param  array<int, array{part_no: ?string, manufacturing_no: ?string, description: ?string, qty: int}>  $materials
     */
    private function kitMaintenanceCell(array $materials): string
    {
        if (empty($materials)) {
            return '';
        }

        return collect($materials)->map(function (array $material) {
            return sprintf(
                '%s | %s | %s | qty: %d',
                $material['part_no'] ?? '-',
                $material['manufacturing_no'] ?? '-',
                $material['description'] ?? '-',
                $material['qty']
            );
        })->implode("\n");
    }

    private function fileName(string $base): string
    {
        return $base.'-'.date('Y-m-d-His').'.xlsx';
    }

    private function dateCell(?string $isoDate): string
    {
        return $isoDate ? BusinessTime::display($isoDate)->format('Y-m-d H:i') : '';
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

    private function categoryNotConfigured(ReportCategoryNotConfiguredException $e): JsonResponse
    {
        return $this->apiResponse(
            statusMessage: 'error',
            message: $e->getMessage(),
            data: null,
            status: 422
        );
    }
}
