<?php

namespace App\Services\V1\Reports;

use App\Models\Organization;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Customer Maintenance Summary — CLIENT ORGANISATION grain. One row per client
 * organization (the dashboard "customer"), carrying its device count,
 * maintenance count, last maintenance date and warranty status.
 *
 * The page is a customer overview, not an activity list: date filters change
 * the maintenance aggregates but never remove a customer from the list. Only
 * `branch_id` and the customer/search filters change which customers appear.
 *
 * All aggregates are correlated subqueries so the list stays paginated at SQL
 * level with no N+1.
 */
class CustomerMaintenanceSummaryReportService
{
    public const NA = 'N/A';

    public const WARRANTY_ALL = 'All In Warranty';

    public const WARRANTY_PARTIAL = 'Partially In Warranty';

    public const WARRANTY_OUT = 'Out Of Warranty';

    /**
     * Maintenance date, matching the details report exactly:
     * COALESCE(ticket_visits.started_at, ticket_report_forms.created_at).
     */
    private const MAINTENANCE_DATE_SQL = 'COALESCE(ticket_visits.started_at, '.
        '(SELECT ticket_report_forms.created_at FROM ticket_report_forms '.
        'WHERE ticket_report_forms.ticket_visit_id = ticket_visits.id LIMIT 1))';

    /**
     * `customer_id` and `organization_id` both carry organizations.id.
     *
     * @param  array<string, mixed>  $filters
     */
    public function resolveOrganizationId(array $filters): ?int
    {
        $id = $filters['organization_id'] ?? $filters['customer_id'] ?? null;

        return ! empty($id) ? (int) $id : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function summaryQuery(array $filters = []): Builder
    {
        $query = Organization::query()
            ->clients()
            ->select('organizations.id', 'organizations.name_en', 'organizations.name_ar')
            ->selectSub($this->devicesCountSub(), 'devices_count')
            ->selectSub($this->maintenanceCountSub($filters), 'maintenance_count')
            ->selectSub($this->lastMaintenanceSub($filters), 'last_maintenance_at')
            ->selectSub($this->warrantySub(), 'warranty_total')
            ->selectSub($this->warrantySub(activeOnly: true), 'warranty_active')
            ->orderBy('organizations.id');

        if ($organizationId = $this->resolveOrganizationId($filters)) {
            $query->where('organizations.id', $organizationId);
        }

        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(function (Builder $q) use ($search): void {
                $q->where('organizations.name_en', 'like', $search)
                    ->orWhere('organizations.name_ar', 'like', $search);
            });
        }

        // Branch = the BioLab/vendor branch the customer is linked to through
        // its own customer branches (branches.biolab_branch_id). A customer
        // linked to several BioLab branches matches if ANY of them is selected.
        if (! empty($filters['branch_id'])) {
            $query->whereExists(function (QueryBuilder $q) use ($filters): void {
                $q->selectRaw('1')
                    ->from('branches as customer_branches')
                    ->whereColumn('customer_branches.organization_id', 'organizations.id')
                    ->whereNull('customer_branches.deleted_at')
                    ->where('customer_branches.biolab_branch_id', $filters['branch_id']);
            });
        }

        if (! empty($filters['warranty_status'])) {
            $query->havingRaw($this->warrantyStatusHaving($filters['warranty_status']));
        }

        return $query;
    }

    /**
     * Owned, non-deleted physical devices.
     */
    private function devicesCountSub(): QueryBuilder
    {
        return DB::table('product_serials')
            ->selectRaw('COUNT(*)')
            ->whereColumn('product_serials.organization_id', 'organizations.id')
            ->whereNull('product_serials.deleted_at');
    }

    /**
     * Maintenance operations = ticket VISITS on the customer's owned devices.
     *
     * Counting visits (not materials) is the whole point: a visit that
     * consumed three spare parts is still one maintenance operation, even
     * though it produces three rows in the details export.
     *
     * @param  array<string, mixed>  $filters
     */
    private function maintenanceCountSub(array $filters): QueryBuilder
    {
        return $this->maintenanceBase($filters)->selectRaw('COUNT(*)');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function lastMaintenanceSub(array $filters): QueryBuilder
    {
        return $this->maintenanceBase($filters)->selectRaw('MAX('.self::MAINTENANCE_DATE_SQL.')');
    }

    /**
     * organization → product_serials → tickets → ticket_visits.
     *
     * @param  array<string, mixed>  $filters
     */
    private function maintenanceBase(array $filters): QueryBuilder
    {
        $query = DB::table('ticket_visits')
            ->join('tickets', function ($join): void {
                $join->on('tickets.id', '=', 'ticket_visits.ticket_id')
                    ->whereNull('tickets.deleted_at');
            })
            ->join('product_serials', function ($join): void {
                $join->on('product_serials.id', '=', 'tickets.product_serial_id')
                    ->whereNull('product_serials.deleted_at');
            })
            ->whereColumn('product_serials.organization_id', 'organizations.id');

        // Date filters narrow the maintenance aggregates only — never the set
        // of customers on the page.
        if (! empty($filters['from_date'])) {
            $query->whereRaw(
                'DATE('.self::MAINTENANCE_DATE_SQL.') >= ?',
                [Carbon::parse($filters['from_date'])->toDateString()]
            );
        }

        if (! empty($filters['to_date'])) {
            $query->whereRaw(
                'DATE('.self::MAINTENANCE_DATE_SQL.') <= ?',
                [Carbon::parse($filters['to_date'])->toDateString()]
            );
        }

        if (! empty($filters['branch_id'])) {
            $query->where('tickets.assigned_branch_id', $filters['branch_id']);
        }

        return $query;
    }

    /**
     * Warranty comes from a real schema source: product_serials.warranty_end_at.
     * `warranty_total` counts devices that actually carry a warranty end date;
     * `warranty_active` counts those still covered today. Devices with no
     * warranty data are excluded from both, so a customer whose devices carry
     * no warranty dates resolves to N/A rather than a fabricated status.
     */
    private function warrantySub(bool $activeOnly = false): QueryBuilder
    {
        $query = DB::table('product_serials')
            ->selectRaw('COUNT(*)')
            ->whereColumn('product_serials.organization_id', 'organizations.id')
            ->whereNull('product_serials.deleted_at')
            ->whereNotNull('product_serials.warranty_end_at');

        if ($activeOnly) {
            $query->whereRaw('DATE(product_serials.warranty_end_at) >= ?', [BusinessTime::today()]);
        }

        return $query;
    }

    /**
     * HAVING clause for the warranty_status filter, expressed over the
     * warranty_total / warranty_active aliases.
     */
    private function warrantyStatusHaving(string $status): string
    {
        return match ($status) {
            self::WARRANTY_ALL => 'warranty_total > 0 AND warranty_active = warranty_total',
            self::WARRANTY_PARTIAL => 'warranty_total > 0 AND warranty_active > 0 AND warranty_active < warranty_total',
            self::WARRANTY_OUT => 'warranty_total > 0 AND warranty_active = 0',
            default => 'warranty_total = 0',
        };
    }

    /**
     * BioLab/vendor branch names per client organization, resolved in one
     * query for a whole page of rows (no N+1).
     *
     * @param  array<int, int>  $organizationIds
     * @param  array<string, mixed>  $filters
     * @return array<int, string> organization id => comma-separated branch names
     */
    public function biolabBranchNames(array $organizationIds, array $filters = []): array
    {
        if (empty($organizationIds)) {
            return [];
        }

        $query = DB::table('branches as customer_branches')
            ->join('branches as biolab_branches', 'biolab_branches.id', '=', 'customer_branches.biolab_branch_id')
            ->whereIn('customer_branches.organization_id', $organizationIds)
            ->whereNull('customer_branches.deleted_at')
            ->whereNull('biolab_branches.deleted_at')
            ->select(
                'customer_branches.organization_id',
                'biolab_branches.id as branch_id',
                'biolab_branches.name_en',
                'biolab_branches.name_ar'
            );

        // With a branch selected, showing just the matching branch is the
        // clearer read (the spec allows either).
        if (! empty($filters['branch_id'])) {
            $query->where('biolab_branches.id', $filters['branch_id']);
        }

        $arabic = str_starts_with(app()->getLocale(), 'ar');

        return $query->get()
            ->groupBy('organization_id')
            ->map(fn ($rows) => $rows
                ->unique('branch_id')
                ->map(fn ($row) => $arabic
                    ? ($row->name_ar ?: $row->name_en)
                    : ($row->name_en ?: $row->name_ar))
                ->filter()
                ->implode(', '))
            ->all();
    }

    /**
     * Canonical summary row shared by the JSON endpoint and the Excel export.
     *
     * @param  array<int, string>  $branchNames
     * @return array<string, mixed>
     */
    public function transformSummaryRow(object $organization, array $branchNames, int $no): array
    {
        $lastMaintenance = $organization->last_maintenance_at;

        return [
            'no' => $no,
            // Always organizations.id — never customers.id.
            'customer' => [
                'id' => (int) $organization->id,
                'name' => $organization->name_en ?: $organization->name_ar ?: self::NA,
            ],
            'biolab_branch' => $branchNames[$organization->id] ?? self::NA,
            'devices_count' => (int) $organization->devices_count,
            'maintenance_count' => (int) $organization->maintenance_count,
            'last_maintenance_date' => $lastMaintenance
                ? Carbon::parse($lastMaintenance)->toDateString()
                : self::NA,
            'warranty_status' => $this->warrantyStatus(
                (int) $organization->warranty_total,
                (int) $organization->warranty_active
            ),
        ];
    }

    /**
     * No device carrying warranty data means N/A — never a guessed status.
     */
    private function warrantyStatus(int $total, int $active): string
    {
        return match (true) {
            $total === 0 => self::NA,
            $active === $total => self::WARRANTY_ALL,
            $active === 0 => self::WARRANTY_OUT,
            default => self::WARRANTY_PARTIAL,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function headings(): array
    {
        return [
            'No.',
            'Customer',
            'BioLab Branch',
            'Devices Count',
            'Maintenance Count',
            'Last Maintenance Date',
            'Warranty Status',
        ];
    }

    /**
     * Flatten a summary row into export cells, in `headings()` order.
     * The Download Details action is deliberately absent from Excel.
     *
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    public function toCells(array $row): array
    {
        return [
            $row['no'],
            $row['customer']['name'],
            $row['biolab_branch'],
            $row['devices_count'],
            $row['maintenance_count'],
            $row['last_maintenance_date'],
            $row['warranty_status'],
        ];
    }
}
