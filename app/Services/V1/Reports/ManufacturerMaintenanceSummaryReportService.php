<?php

namespace App\Services\V1\Reports;

use App\Models\Manufacturer;
use App\Models\ReceivedByOption;
use App\Models\TicketReportForm;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Manufacturer Maintenance Summary — MANUFACTURER grain. One row per
 * manufacturer, carrying the number of submitted maintenance reports on its
 * devices plus a breakdown across the received_by service types.
 *
 * Maintenance operation grain: ONE SUBMITTED ticket_report_forms ROW. Spare
 * parts (materials_used) never create maintenance operations, so a visit that
 * consumed five parts still counts once.
 *
 * The manufacturer always comes from the serviced device:
 *   ticket_report_forms → ticket_visits → tickets → product_serials
 *   → products → manufacturers
 * never from the customer or the branch.
 *
 * Because a single report form can carry several received_by options, the
 * option columns are independent COUNT(DISTINCT ...) tallies over the same
 * report forms. A form with both Warranty and PPM adds 1 to the total, 1 to
 * warranty_count and 1 to ppm_count, so the option columns can legitimately
 * sum to more than total_maintenance_count.
 *
 * This is an aggregated MANAGEMENT report, so it supports only management-level
 * filters: from_date, to_date, manufacturer_id and branch_id. Operation-level
 * filters (customer/organization, customer-name search, serial_no, per-option
 * drill-down) belong to the detail reports and are deliberately unsupported on
 * both the summary and the details export.
 *
 * Devices whose product has manufacturer_id = NULL are old data with no
 * manufacturer to attribute them to. The INNER JOIN onto `products` excludes
 * them by design — there is intentionally no "Unknown Manufacturer" row.
 */
class ManufacturerMaintenanceSummaryReportService
{
    public const NA = 'N/A';

    /**
     * The nine dashboard service types, in report column order.
     *
     * `code` is the stable received_by_options.code when the option has one;
     * options that carry no code are resolved by exact (lowercased, trimmed)
     * label match against `label` / `options_en`. Label variants exist because
     * production data carries typos (option 1 is labelled "Warrany" while its
     * options_en is "Warranty").
     *
     * @var array<string, array{code: ?string, labels: list<string>}>
     */
    public const COLUMNS = [
        'warranty_count' => ['code' => null, 'labels' => ['warranty', 'warrany']],
        'full_service_count' => ['code' => null, 'labels' => ['full service']],
        'on_call_count' => ['code' => 'on_call', 'labels' => ['on call', 'oncall', 'by call', 'bycall']],
        'service_count' => ['code' => null, 'labels' => ['service']],
        'emergency_call_count' => ['code' => 'emergency_call', 'labels' => ['emergency call', 'emergency']],
        'visit_count' => ['code' => null, 'labels' => ['visit']],
        'installation_count' => ['code' => 'installation', 'labels' => ['installation']],
        'ppm_count' => ['code' => 'ppm', 'labels' => ['ppm']],
        'workshop_count' => ['code' => 'workshop', 'labels' => ['workshop']],
    ];

    /**
     * Maintenance date, matching the convention used by the other maintenance
     * reports: COALESCE(ticket_visits.started_at, ticket_report_forms.created_at).
     * ProductSerial.operating_date is deliberately NOT used — it is a device
     * commissioning date, not a maintenance date.
     */
    private const MAINTENANCE_DATE_SQL =
        'COALESCE(ticket_visits.started_at, ticket_report_forms.created_at)';

    /** @var array<string, list<int>>|null resolved column => option ids */
    private ?array $resolvedOptionIds = null;

    // ------------------------------------------------------------------
    // received_by option resolution
    // ------------------------------------------------------------------

    /**
     * Map each report column to the received_by_options IDs that feed it.
     *
     * Codes win when present; otherwise the label variants are matched. The
     * whole table is read once per request, so adding a tenth dashboard option
     * never costs an extra query.
     *
     * @return array<string, list<int>>
     */
    public function optionIdsByColumn(): array
    {
        if ($this->resolvedOptionIds !== null) {
            return $this->resolvedOptionIds;
        }

        $options = ReceivedByOption::query()
            ->select('id', 'code', 'label', 'options_en')
            ->get();

        $resolved = [];

        foreach (self::COLUMNS as $column => $spec) {
            $byCode = $spec['code'] === null
                ? collect()
                : $options->where('code', $spec['code']);

            $matches = $byCode->isNotEmpty()
                ? $byCode
                : $options->filter(fn ($option) => in_array(
                    mb_strtolower(trim((string) ($option->label ?? ''))),
                    $spec['labels'],
                    true
                ) || in_array(
                    mb_strtolower(trim((string) ($option->getRawOriginal('options_en') ?? ''))),
                    $spec['labels'],
                    true
                ));

            $resolved[$column] = $matches->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }

        return $this->resolvedOptionIds = $resolved;
    }

    /**
     * SQL predicate matching a report form whose received_by array contains any
     * of the given option IDs.
     *
     * `received_by` is a longtext column holding a JSON array, and IDs have
     * historically been stored both as numbers and as strings — the same
     * both-shapes check ReportQueryService uses. JSON_VALID guards forms whose
     * column holds a non-JSON legacy value, which would otherwise make
     * JSON_CONTAINS raise instead of simply not matching.
     *
     * @param  list<int>  $optionIds
     */
    private function receivedByPredicate(array $optionIds): ?string
    {
        if (empty($optionIds)) {
            return null;
        }

        $checks = [];

        foreach ($optionIds as $optionId) {
            $id = (int) $optionId;
            $checks[] = "JSON_CONTAINS(ticket_report_forms.received_by, '{$id}')";
            $checks[] = "JSON_CONTAINS(ticket_report_forms.received_by, '\"{$id}\"')";
        }

        return 'ticket_report_forms.received_by IS NOT NULL'
            .' AND JSON_VALID(ticket_report_forms.received_by)'
            .' AND ('.implode(' OR ', $checks).')';
    }

    // ------------------------------------------------------------------
    // Level 1 — summary over all manufacturers
    // ------------------------------------------------------------------

    /**
     * One row per manufacturer that has at least one submitted maintenance
     * report under the current filters. Manufacturers with no maintenance are
     * excluded: this is an activity report, so an all-zero row would be noise.
     *
     * Everything is aggregated in a single grouped query — no per-row
     * subqueries and no N+1.
     *
     * @param  array<string, mixed>  $filters
     */
    public function summaryQuery(array $filters = []): Builder
    {
        $query = Manufacturer::query()
            ->select('manufacturers.id', 'manufacturers.name_en', 'manufacturers.name_ar')
            ->join('products', 'products.manufacturer_id', '=', 'manufacturers.id')
            ->join('product_serials', function ($join): void {
                $join->on('product_serials.product_id', '=', 'products.id')
                    ->whereNull('product_serials.deleted_at');
            })
            ->join('tickets', function ($join): void {
                $join->on('tickets.product_serial_id', '=', 'product_serials.id')
                    ->whereNull('tickets.deleted_at');
            })
            ->join('ticket_visits', 'ticket_visits.ticket_id', '=', 'tickets.id')
            ->join('ticket_report_forms', 'ticket_report_forms.ticket_visit_id', '=', 'ticket_visits.id')
            ->selectRaw('COUNT(DISTINCT ticket_report_forms.id) as total_maintenance_count')
            ->groupBy('manufacturers.id', 'manufacturers.name_en', 'manufacturers.name_ar')
            ->orderBy('manufacturers.id');

        foreach ($this->optionIdsByColumn() as $column => $optionIds) {
            $predicate = $this->receivedByPredicate($optionIds);

            // An option this environment does not have configured reports a
            // hard 0 rather than silently borrowing another column's counts.
            $query->selectRaw($predicate === null
                ? "0 as {$column}"
                : "COUNT(DISTINCT CASE WHEN ({$predicate}) THEN ticket_report_forms.id END) as {$column}");
        }

        $this->applySummaryFilters($query, $filters);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applySummaryFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['manufacturer_id'])) {
            $query->where('manufacturers.id', (int) $filters['manufacturer_id']);
        }

        // `branch_id` is the BioLab/vendor branch that serviced the ticket —
        // the same "Branch" every other operational report shows.
        if (! empty($filters['branch_id'])) {
            $query->where('tickets.assigned_branch_id', $filters['branch_id']);
        }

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
    }

    /**
     * Canonical summary row shared by the JSON endpoint and the Excel export.
     *
     * @return array<string, mixed>
     */
    public function transformSummaryRow(object $manufacturer, int $no): array
    {
        $row = [
            'no' => $no,
            'manufacturer_id' => (int) $manufacturer->id,
            'manufacturer_name' => $this->localizedName($manufacturer),
            'total_maintenance_count' => (int) $manufacturer->total_maintenance_count,
        ];

        foreach (array_keys(self::COLUMNS) as $column) {
            $row[$column] = (int) ($manufacturer->{$column} ?? 0);
        }

        return $row;
    }

    private function localizedName(object $model): string
    {
        return str_starts_with(app()->getLocale(), 'ar')
            ? ($model->name_ar ?: $model->name_en ?: self::NA)
            : ($model->name_en ?: $model->name_ar ?: self::NA);
    }

    /**
     * @return array<int, string>
     */
    public static function headings(): array
    {
        return [
            'No.',
            'Manufacturer',
            'Total Maintenance',
            'Warranty',
            'Full service',
            'On call',
            'service',
            'Emergency call',
            'Visit',
            'Installation',
            'PPM',
            'Workshop',
        ];
    }

    /**
     * Flatten a summary row into export cells, in `headings()` order. The
     * Download Details action is deliberately absent from Excel.
     *
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    public function toCells(array $row): array
    {
        $cells = [
            $row['no'],
            $row['manufacturer_name'],
            $row['total_maintenance_count'],
        ];

        foreach (array_keys(self::COLUMNS) as $column) {
            $cells[] = $row[$column];
        }

        return $cells;
    }

    // ------------------------------------------------------------------
    // Level 2 — per-manufacturer details
    // ------------------------------------------------------------------

    /**
     * REPORT-FORM grain: exactly one row per maintenance operation, so the
     * detail sheet row count always equals total_maintenance_count for the
     * manufacturer under the same filters. Multi-option forms stay a single
     * row with their options listed together.
     *
     * @param  array<string, mixed>  $filters
     */
    public function detailsQuery(int $manufacturerId, array $filters = []): Builder
    {
        $query = TicketReportForm::query()
            ->select('ticket_report_forms.*')
            ->join('ticket_visits', 'ticket_visits.id', '=', 'ticket_report_forms.ticket_visit_id')
            ->join('tickets', function ($join): void {
                $join->on('tickets.id', '=', 'ticket_visits.ticket_id')
                    ->whereNull('tickets.deleted_at');
            })
            ->join('product_serials', function ($join): void {
                $join->on('product_serials.id', '=', 'tickets.product_serial_id')
                    ->whereNull('product_serials.deleted_at');
            })
            ->join('products', 'products.id', '=', 'product_serials.product_id')
            ->where('products.manufacturer_id', $manufacturerId)
            ->with([
                'ticketVisit.engineer.employee',
                'ticketVisit.ticket.customer.organization',
                'ticketVisit.ticket.productSerial.product',
            ])
            ->orderByRaw(self::MAINTENANCE_DATE_SQL.' ASC')
            ->orderBy('ticket_report_forms.id');

        $this->applyDetailFilters($query, $filters);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyDetailFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['branch_id'])) {
            $query->where('tickets.assigned_branch_id', $filters['branch_id']);
        }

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
    }

    /**
     * Turn report forms into detail rows. Option labels for the whole page are
     * resolved in one query, so a 500-row sheet costs one lookup, not 500.
     *
     * @param  Collection<int, TicketReportForm>  $forms
     * @return Collection<int, array<string, mixed>>
     */
    public function buildDetailRows(Collection $forms): Collection
    {
        $labels = $this->optionLabels();

        return $forms->values()->map(function (TicketReportForm $form, int $index) use ($labels): array {
            $visit = $form->ticketVisit;
            $ticket = $visit?->ticket;
            $serial = $ticket?->productSerial;
            $organization = $ticket?->customer?->organization;
            $date = $visit?->started_at ?? $form->created_at;

            return [
                'no' => $index + 1,
                'serial_no' => $serial?->serial_number ?: self::NA,
                'customer' => $organization
                    ? $this->localizedName($organization)
                    : self::NA,
                'engineer' => $visit?->engineer?->employee?->name ?: self::NA,
                'device' => $serial?->product ? $this->localizedName($serial->product) : self::NA,
                'date' => $date ? Carbon::parse($date)->toDateString() : self::NA,
                'received_by_options' => $this->receivedByLabels($form, $labels),
            ];
        });
    }

    /**
     * Selected options for one form, comma-separated in the dashboard's own
     * option order (e.g. "Warranty, PPM").
     *
     * @param  array<int, string>  $labels
     */
    private function receivedByLabels(TicketReportForm $form, array $labels): string
    {
        $selected = $form->received_by;

        if (! is_array($selected) || empty($selected)) {
            return self::NA;
        }

        $names = collect($selected)
            ->map(fn ($id) => $labels[(int) $id] ?? null)
            ->filter()
            ->unique()
            ->values();

        return $names->isEmpty() ? self::NA : $names->implode(', ');
    }

    /**
     * @return array<int, string> option id => locale-aware label
     */
    private function optionLabels(): array
    {
        $arabic = str_starts_with(app()->getLocale(), 'ar');

        return ReceivedByOption::query()
            ->select('id', 'label', 'options_en', 'options_ar')
            ->get()
            ->mapWithKeys(function ($option) use ($arabic): array {
                $en = $option->getRawOriginal('options_en') ?: $option->label;
                $ar = $option->getRawOriginal('options_ar') ?: $option->label;

                return [(int) $option->id => (string) ($arabic ? ($ar ?: $en) : ($en ?: $ar))];
            })
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function detailHeadings(): array
    {
        return [
            'Serial No',
            'Customer',
            'Engineer',
            'Instrument / Device Name',
            'Date',
            'Received By Options',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    public function toDetailCells(array $row): array
    {
        return [
            $row['serial_no'],
            $row['customer'],
            $row['engineer'],
            $row['device'],
            $row['date'],
            $row['received_by_options'],
        ];
    }
}
