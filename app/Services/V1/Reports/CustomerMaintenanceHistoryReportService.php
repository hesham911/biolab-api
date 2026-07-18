<?php

namespace App\Services\V1\Reports;

use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Models\TicketVisit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Detail rows for the Customer Maintenance Summary report — the per-customer
 * "Download Details" export served by CustomerMaintenanceOverviewController.
 *
 * Grain: DEVICE SERIAL × MAINTENANCE VISIT × MATERIAL ITEM. The sheet is flat
 * and filterable — device/customer values repeat down the rows and nothing is
 * merged.
 *
 * The report is always scoped to exactly one client organization. As in the
 * rest of the reports module, the dashboard "customer" IS the client
 * organization (organizations.id); `customer_id` is the legacy alias for
 * `organization_id` and never refers to customers.id.
 *
 * Devices come from product_serials.organization_id; maintenance is reached
 * through ProductSerial → tickets → ticket_visits → ticket_report_forms, and
 * spare parts from ticket_report_forms.materials_used.
 */
class CustomerMaintenanceHistoryReportService
{
    public const NA = 'N/A';

    private const NO_MATERIALS = 'No spare parts used';

    private const NO_MAINTENANCE = 'No maintenance found';

    /**
     * Maintenance date expression, matching the documented rule:
     * COALESCE(ticket_visits.started_at, ticket_report_forms.created_at).
     * Written as a correlated subquery so it can be applied to any builder
     * over ticket_visits without forcing a join.
     */
    private const MAINTENANCE_DATE_SQL = 'DATE(COALESCE(ticket_visits.started_at, '.
        '(SELECT ticket_report_forms.created_at FROM ticket_report_forms '.
        'WHERE ticket_report_forms.ticket_visit_id = ticket_visits.id LIMIT 1)))';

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
     * Device-grain builder: every serial owned by the selected client
     * organization, with the whole maintenance graph eager loaded so row
     * building never issues per-row queries.
     *
     * @param  array<string, mixed>  $filters
     */
    public function devicesQuery(array $filters): Builder
    {
        $organizationId = $this->resolveOrganizationId($filters);

        $query = ProductSerial::query()
            ->with([
                'organization',
                'product.manufacturer',
                'tickets' => fn ($q) => $this->applyBranch($q->withoutTrashed(), $filters)->with([
                    'assignedBranch',
                    'visits' => fn ($visits) => $this->applyMaintenanceDateRange($visits, $filters)
                        ->with(['engineer.employee', 'reportForm'])
                        ->orderBy('ticket_visits.started_at'),
                ]),
            ])
            ->where('organization_id', $organizationId);

        if (! empty($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }

        if (! empty($filters['product_serial_id'])) {
            $query->whereKey($filters['product_serial_id']);
        }

        if (! empty($filters['serial_no'])) {
            $query->where('serial_number', 'like', '%'.$filters['serial_no'].'%');
        }

        // With a date filter the report focuses on maintenance activity inside
        // the window, so devices with no matching visit drop out entirely.
        // Without one, every owned device is listed (see buildRows).
        if ($this->hasDateFilter($filters)) {
            $query->whereHas('tickets', fn (Builder $tickets) => $this->applyBranch($tickets->withoutTrashed(), $filters)
                ->whereHas('visits', fn (Builder $visits) => $this->applyMaintenanceDateRange($visits, $filters))
            );
        }

        return $query->orderBy('id');
    }

    /**
     * `branch_id` is the BioLab/vendor branch that serviced the ticket
     * (tickets.assigned_branch_id) — the same "Branch" every other operational
     * report shows. It deliberately does NOT filter product_serials.branch_id,
     * which is a different (customer-side) linkage.
     *
     * @param  array<string, mixed>  $filters
     */
    private function applyBranch(Builder|Relation $tickets, array $filters): Builder|Relation
    {
        if (! empty($filters['branch_id'])) {
            $tickets->where('tickets.assigned_branch_id', $filters['branch_id']);
        }

        return $tickets;
    }

    /**
     * Flatten the device graph into export/JSON rows.
     *
     * One row per material; one row per visit when the visit used no
     * materials; one row per device when the device has no maintenance at all
     * (only reachable when no date filter is applied).
     *
     * @param  Collection<int, ProductSerial>  $serials
     * @return Collection<int, array<string, mixed>>
     */
    public function buildRows(Collection $serials): Collection
    {
        $rows = collect();

        foreach ($serials as $serial) {
            $visits = $this->orderedVisits($serial);

            if ($visits->isEmpty()) {
                $rows->push($this->deviceRow($serial, null, null, null, self::NO_MAINTENANCE));

                continue;
            }

            foreach ($visits as [$ticket, $visit]) {
                $materials = $visit->reportForm?->getMaterialsSummary() ?? [];

                if (empty($materials)) {
                    $rows->push($this->deviceRow($serial, $ticket, $visit, null, $this->visitDescription($visit, self::NO_MATERIALS)));

                    continue;
                }

                foreach ($materials as $material) {
                    $rows->push($this->deviceRow(
                        $serial,
                        $ticket,
                        $visit,
                        $material,
                        $material['description'] ?? $this->visitDescription($visit, self::NA)
                    ));
                }
            }
        }

        return $rows->values()->map(function (array $row, int $index): array {
            $row['no'] = $index + 1;

            return $row;
        });
    }

    /**
     * Every visit of every ticket on a serial, oldest first, paired with its
     * ticket so branch/ticket columns resolve without extra lookups.
     *
     * @return Collection<int, array{0: Ticket, 1: TicketVisit}>
     */
    private function orderedVisits(ProductSerial $serial): Collection
    {
        return $serial->tickets
            ->flatMap(fn (Ticket $ticket) => $ticket->visits->map(fn (TicketVisit $visit) => [$ticket, $visit]))
            ->sortBy(fn (array $pair) => $this->maintenanceDate($pair[1])?->getTimestamp() ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * Canonical flat row shared by the JSON endpoint and the Excel export.
     *
     * @param  array{part_no: ?string, manufacturing_no: ?string, description: ?string, qty: int}|null  $material
     * @return array<string, mixed>
     */
    private function deviceRow(
        ProductSerial $serial,
        ?Ticket $ticket,
        ?TicketVisit $visit,
        ?array $material,
        string $description,
    ): array {
        $maintenanceDate = $visit ? $this->maintenanceDate($visit) : null;
        $organization = $serial->organization;
        $product = $serial->product;

        return [
            'no' => 0, // assigned in buildRows once the flat order is final
            'window' => $this->warrantyWindow($serial),
            'customer' => $organization ? [
                'id' => $organization->id,
                'name' => $organization->name_en ?? $organization->name_ar,
            ] : null,
            'manufacturer' => $product?->manufacturer?->name_en ?? $product?->manufacturer?->name_ar ?? self::NA,
            'instrument_model' => $product?->model ?? self::NA,
            'instrument' => $product?->name ?? self::NA,
            'product_id' => $serial->product_id,
            'product_serial_id' => $serial->id,
            'serial_no' => $serial->serial_number ?? self::NA,
            'maintenance_date' => $maintenanceDate?->toDateString() ?? self::NA,
            'ticket_no' => $ticket ? (string) $ticket->id : self::NA,
            'visit_id' => $visit?->id ?? self::NA,
            'engineer' => $visit?->engineer?->employee?->name ?? self::NA,
            'branch' => $ticket?->assignedBranch?->name ?? self::NA,
            'description' => $description !== '' ? $description : self::NA,
            'part_no' => $material['part_no'] ?? self::NA,
            'mat_no' => $material['manufacturing_no'] ?? self::NA,
            'number_of_parts' => $material['qty'] ?? self::NA,
            'warranty' => $this->warrantyStatus($serial, $maintenanceDate),
        ];
    }

    /**
     * Material rows without their own description, and visits with no
     * materials at all, fall back to the report form's work summary.
     */
    private function visitDescription(TicketVisit $visit, string $fallback): string
    {
        $action = $visit->reportForm?->action;

        return filled($action) ? $action : $fallback;
    }

    private function maintenanceDate(TicketVisit $visit): ?Carbon
    {
        return $visit->started_at ?? $visit->reportForm?->created_at;
    }

    /**
     * Contract/warranty window from the product serial. Never invented — a
     * serial with no warranty dates renders as N/A.
     */
    private function warrantyWindow(ProductSerial $serial): string
    {
        $start = $serial->warranty_start_at;
        $end = $serial->warranty_end_at;

        if (! $start && ! $end) {
            return self::NA;
        }

        return ($start?->toDateString() ?? self::NA).' - '.($end?->toDateString() ?? self::NA);
    }

    /**
     * Warranty status is derived only from a real warranty_end_at on the
     * serial, evaluated at the maintenance date (or today for devices with no
     * maintenance). No warranty end date means N/A.
     */
    private function warrantyStatus(ProductSerial $serial, ?Carbon $maintenanceDate): string
    {
        $end = $serial->warranty_end_at;

        if (! $end) {
            return self::NA;
        }

        return ($maintenanceDate ?? Carbon::now())->lessThanOrEqualTo($end)
            ? 'In Warranty'
            : 'Out of Warranty';
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function hasDateFilter(array $filters): bool
    {
        return ! empty($filters['from_date']) || ! empty($filters['to_date']);
    }

    /**
     * The date filter applies to the maintenance date only.
     *
     * Accepts either an Eloquent builder (whereHas) or the HasMany relation
     * handed to a constrained eager load — both apply the same predicate.
     *
     * @param  array<string, mixed>  $filters
     */
    private function applyMaintenanceDateRange(Builder|Relation $visits, array $filters): Builder|Relation
    {
        if (! empty($filters['from_date'])) {
            $visits->whereRaw(
                self::MAINTENANCE_DATE_SQL.' >= ?',
                [Carbon::parse($filters['from_date'])->toDateString()]
            );
        }

        if (! empty($filters['to_date'])) {
            $visits->whereRaw(
                self::MAINTENANCE_DATE_SQL.' <= ?',
                [Carbon::parse($filters['to_date'])->toDateString()]
            );
        }

        return $visits;
    }

    /**
     * Excel/JSON column order, kept in one place so the export headings and
     * the flattened cells can never drift apart.
     *
     * @return array<int, string>
     */
    public static function headings(): array
    {
        return [
            'No.',
            'Window: Start - End',
            'Customer',
            'Manf.',
            'Instrument Model',
            'Instrument / Device',
            'Serial No.',
            'Maintenance Date',
            'Ticket No.',
            'Visit ID',
            'Engineer',
            'Branch',
            'DESCRIPTION',
            'Part No.',
            'Mat. No',
            'Number of Parts',
            'Warranty',
        ];
    }

    /**
     * Flatten a canonical row into export cells, in `headings()` order.
     *
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    public function toCells(array $row): array
    {
        return [
            $row['no'],
            $row['window'],
            $row['customer']['name'] ?? self::NA,
            $row['manufacturer'],
            $row['instrument_model'],
            $row['instrument'],
            $row['serial_no'],
            $row['maintenance_date'],
            $row['ticket_no'],
            $row['visit_id'],
            $row['engineer'],
            $row['branch'],
            $row['description'],
            $row['part_no'],
            $row['mat_no'],
            $row['number_of_parts'],
            $row['warranty'],
        ];
    }
}
