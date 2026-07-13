<?php

namespace App\Services\V1\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Enum\TicketPriorityEnum;
use App\Exceptions\ReportCategoryNotConfiguredException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\ReceivedByOption;
use App\Models\TicketReportForm;
use App\Models\TicketVisit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Single source of truth for the operational reports module. Both the JSON
 * endpoints and the Excel exports consume these builders and row
 * transformers, so business rules live in exactly one place.
 */
class ReportQueryService
{
    /**
     * Resolve a stable category code to the received_by_options ID for this
     * environment. Fails fast instead of silently returning a wrong report.
     */
    public function categoryOptionId(ReceivedByCategoryEnum $category): int
    {
        $optionId = ReceivedByOption::query()->where('code', $category->value)->value('id');

        if (! $optionId) {
            throw new ReportCategoryNotConfiguredException($category);
        }

        return (int) $optionId;
    }

    /**
     * Shared REPORT_FORM/VISIT-grain builder used by the Emergency,
     * Installation, PPM, Workshop, Bycall, Visitforque, and Accomplished
     * reports. Rows are ticket visits with their submitted report form.
     *
     * @param  array<string, mixed>  $filters
     */
    public function baseVisitQuery(array $filters = []): Builder
    {
        $query = TicketVisit::query()
            ->with([
                'engineer.employee',
                'ticket.customer.employee',
                'ticket.customer.organization',
                'ticket.productSerial.product.manufacturer',
                'ticket.assignedBranch',
                'reportForm',
            ])
            ->whereHas('ticket', fn (Builder $q) => $q->withoutTrashed());

        if (! empty($filters['branch_id'])) {
            $query->whereHas('ticket', fn (Builder $q) => $q->where('assigned_branch_id', $filters['branch_id']));
        }

        if (! empty($filters['engineer_id'])) {
            $query->where('engineer_id', $filters['engineer_id']);
        }

        if (! empty($filters['customer_id'])) {
            $query->whereHas('ticket', fn (Builder $q) => $q->where('customer_id', $filters['customer_id']));
        }

        if (! empty($filters['product_id'])) {
            $query->whereHas('ticket.productSerial', fn (Builder $q) => $q->where('product_id', $filters['product_id']));
        }

        if (! empty($filters['product_serial_id'])) {
            $query->whereHas('ticket', fn (Builder $q) => $q->where('product_serial_id', $filters['product_serial_id']));
        }

        if (! empty($filters['serial_no'])) {
            $query->whereHas('ticket.productSerial', fn (Builder $q) => $q->where('serial_number', 'like', '%'.$filters['serial_no'].'%'));
        }

        if (array_key_exists('job_completed', $filters) && $filters['job_completed'] !== null && $filters['job_completed'] !== '') {
            $completed = filter_var($filters['job_completed'], FILTER_VALIDATE_BOOLEAN);
            $query->whereHas('reportForm', fn (Builder $q) => $q->where('job_completed', $completed));
        }

        if (! empty($filters['type'])) {
            $query->whereHas('ticket', fn (Builder $q) => $q->where('type', $filters['type']));
        }

        $this->applyVisitDateRange($query, $filters);

        return $query;
    }

    /**
     * Visit date filter. `ticket_visits.started_at` is the primary report
     * date, falling back to `ended_at` when a visit has no start timestamp.
     */
    private function applyVisitDateRange(Builder $query, array $filters, string $table = 'ticket_visits'): void
    {
        if (! empty($filters['from_date'])) {
            $query->whereRaw(
                "DATE(COALESCE({$table}.started_at, {$table}.ended_at)) >= ?",
                [Carbon::parse($filters['from_date'])->toDateString()]
            );
        }

        if (! empty($filters['to_date'])) {
            $query->whereRaw(
                "DATE(COALESCE({$table}.started_at, {$table}.ended_at)) <= ?",
                [Carbon::parse($filters['to_date'])->toDateString()]
            );
        }
    }

    /**
     * Reports 1, 3, 4, 5, 6 — identity is the received_by category on the
     * submitted report form, resolved through the stable code.
     */
    public function categoryVisitQuery(ReceivedByCategoryEnum $category, array $filters = []): Builder
    {
        $optionId = $this->categoryOptionId($category);

        return $this->baseVisitQuery($filters)
            ->whereHas('reportForm', function (Builder $q) use ($optionId) {
                $q->where(function (Builder $sub) use ($optionId) {
                    $sub->whereJsonContains('received_by', $optionId)
                        ->orWhereJsonContains('received_by', (string) $optionId);
                });
            })
            ->orderByDesc('ticket_visits.started_at');
    }

    /**
     * Report 2 — Visitforque: visits on urgent-priority tickets that have a
     * real measured duration. Urgent tickets without a visit produce no rows.
     */
    public function visitforqueQuery(array $filters = []): Builder
    {
        return $this->baseVisitQuery($filters)
            ->whereHas('ticket', fn (Builder $q) => $q->where('priority', TicketPriorityEnum::URGENT->value))
            ->whereNotNull('started_at')
            ->whereNotNull('ended_at')
            ->whereColumn('ended_at', '>', 'started_at')
            ->orderByDesc('ticket_visits.started_at');
    }

    /**
     * Report 8 — Accomplished Work / Less Labor Hour: every completed
     * work item (no grouping, no MIN), ordered fastest to slowest.
     */
    public function accomplishedWorkQuery(array $filters = []): Builder
    {
        return $this->baseVisitQuery($filters)
            ->whereHas('reportForm', fn (Builder $q) => $q->where('job_completed', true))
            ->whereNotNull('started_at')
            ->whereNotNull('ended_at')
            ->whereColumn('ended_at', '>', 'started_at')
            ->orderByRaw('TIMESTAMPDIFF(MINUTE, ticket_visits.started_at, ticket_visits.ended_at) ASC');
    }

    /**
     * Report 9 — Unaccomplished / Pending: REPORT_FORM grain, defined solely
     * by job_completed = false on a submitted form. Date filtering uses the
     * visit's started_at and falls back to the form's created_at.
     */
    public function unaccomplishedQuery(array $filters = []): Builder
    {
        $query = TicketReportForm::query()
            ->select('ticket_report_forms.*')
            ->join('ticket_visits', 'ticket_visits.id', '=', 'ticket_report_forms.ticket_visit_id')
            ->with([
                'ticketVisit.engineer.employee',
                'ticketVisit.ticket.customer.employee',
                'ticketVisit.ticket.customer.organization',
                'ticketVisit.ticket.productSerial.product',
                'ticketVisit.ticket.assignedBranch',
            ])
            ->where('ticket_report_forms.job_completed', false)
            ->whereHas('ticketVisit.ticket', fn (Builder $q) => $q->withoutTrashed());

        if (! empty($filters['branch_id'])) {
            $query->whereHas('ticketVisit.ticket', fn (Builder $q) => $q->where('assigned_branch_id', $filters['branch_id']));
        }

        if (! empty($filters['engineer_id'])) {
            $query->where('ticket_visits.engineer_id', $filters['engineer_id']);
        }

        if (! empty($filters['customer_id'])) {
            $query->whereHas('ticketVisit.ticket', fn (Builder $q) => $q->where('customer_id', $filters['customer_id']));
        }

        if (! empty($filters['product_id'])) {
            $query->whereHas('ticketVisit.ticket.productSerial', fn (Builder $q) => $q->where('product_id', $filters['product_id']));
        }

        if (! empty($filters['serial_no'])) {
            $query->whereHas('ticketVisit.ticket.productSerial', fn (Builder $q) => $q->where('serial_number', 'like', '%'.$filters['serial_no'].'%'));
        }

        if (! empty($filters['from_date'])) {
            $query->whereRaw(
                'DATE(COALESCE(ticket_visits.started_at, ticket_report_forms.created_at)) >= ?',
                [Carbon::parse($filters['from_date'])->toDateString()]
            );
        }

        if (! empty($filters['to_date'])) {
            $query->whereRaw(
                'DATE(COALESCE(ticket_visits.started_at, ticket_report_forms.created_at)) <= ?',
                [Carbon::parse($filters['to_date'])->toDateString()]
            );
        }

        return $query->orderByDesc('ticket_report_forms.created_at');
    }

    /**
     * Report 7 — Labor Hours: ENGINEER × ASSIGNED-BRANCH aggregate over the
     * portion of each closed visit that overlaps the selected range
     * (effective_start = max(started_at, from), effective_end = min(ended_at, to)).
     * Defaults to the current month when no range is given, matching the
     * existing OldReportsController convention.
     *
     * @return array{query: Builder, from: Carbon, to: Carbon}
     */
    public function laborHoursQuery(array $filters = []): array
    {
        $from = ! empty($filters['from_date'])
            ? Carbon::parse($filters['from_date'])->startOfDay()
            : Carbon::now()->startOfMonth();
        $to = ! empty($filters['to_date'])
            ? Carbon::parse($filters['to_date'])->endOfDay()
            : Carbon::now()->endOfMonth();

        $query = TicketVisit::query()
            ->join('tickets', 'tickets.id', '=', 'ticket_visits.ticket_id')
            ->whereNull('tickets.deleted_at')
            ->whereNotNull('ticket_visits.started_at')
            ->whereNotNull('ticket_visits.ended_at')
            ->where('ticket_visits.started_at', '<', $to)
            ->where('ticket_visits.ended_at', '>', $from)
            ->groupBy('ticket_visits.engineer_id', 'tickets.assigned_branch_id')
            ->selectRaw(
                'ticket_visits.engineer_id, tickets.assigned_branch_id, '.
                'SUM(GREATEST(TIMESTAMPDIFF(MINUTE, GREATEST(ticket_visits.started_at, ?), LEAST(ticket_visits.ended_at, ?)), 0)) as total_minutes',
                [$from, $to]
            )
            ->havingRaw('total_minutes > 0')
            ->orderByDesc('total_minutes');

        if (! empty($filters['branch_id'])) {
            $query->where('tickets.assigned_branch_id', $filters['branch_id']);
        }

        if (! empty($filters['engineer_id'])) {
            $query->where('ticket_visits.engineer_id', $filters['engineer_id']);
        }

        return ['query' => $query, 'from' => $from, 'to' => $to];
    }

    /**
     * Report 10 — Customer Devices: PRODUCT_SERIAL grain.
     */
    public function customerDevicesQuery(array $filters = []): Builder
    {
        $query = ProductSerial::query()
            ->with(['product.manufacturer', 'organization', 'branch'])
            ->whereNotNull('organization_id');

        if (! empty($filters['organization_id'])) {
            $query->where('organization_id', $filters['organization_id']);
        }

        if (! empty($filters['customer_id'])) {
            $organizationId = Customer::query()->whereKey($filters['customer_id'])->value('organization_id');
            $query->where('organization_id', $organizationId ?? 0);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        if (! empty($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }

        if (! empty($filters['serial_no'])) {
            $query->where('serial_number', 'like', '%'.$filters['serial_no'].'%');
        }

        if (! empty($filters['from_date'])) {
            $query->whereDate('operating_date', '>=', Carbon::parse($filters['from_date'])->toDateString());
        }

        if (! empty($filters['to_date'])) {
            $query->whereDate('operating_date', '<=', Carbon::parse($filters['to_date'])->toDateString());
        }

        return $query->orderByDesc('id');
    }

    /**
     * Report 11 — Customers Data: BRANCH aggregate with a distinct customer
     * count over branch_customer (duplicate pivot rows never inflate it;
     * soft-deleted customers are excluded).
     */
    public function customersDataQuery(array $filters = []): Builder
    {
        $query = Branch::query()
            ->leftJoin('branch_customer', 'branch_customer.branch_id', '=', 'branches.id')
            ->leftJoin('customers', function ($join) {
                $join->on('customers.id', '=', 'branch_customer.customer_id')
                    ->whereNull('customers.deleted_at');
            })
            ->groupBy('branches.id')
            ->select('branches.id', 'branches.name_en', 'branches.name_ar')
            ->selectRaw('COUNT(DISTINCT customers.id) as customers_count')
            ->orderBy('branches.id');

        if (! empty($filters['branch_id'])) {
            $query->where('branches.id', $filters['branch_id']);
        }

        return $query;
    }

    /**
     * Report 11 export — customers attached to one branch, with details.
     */
    public function branchCustomersQuery(Branch $branch): Builder
    {
        return Customer::query()
            ->with(['employee', 'organization'])
            ->whereHas('branches', fn (Builder $q) => $q->where('branches.id', $branch->id))
            ->orderBy('customers.id');
    }

    // ---------------------------------------------------------------------
    // Row transformers (shared by JSON endpoints and Excel exports)
    // ---------------------------------------------------------------------

    /**
     * Canonical row for REPORT_FORM/VISIT-grain reports.
     *
     * @return array<string, mixed>
     */
    public function transformVisitRow(TicketVisit $visit, bool $withKitMaintenance = false): array
    {
        $ticket = $visit->ticket;
        $reportForm = $visit->reportForm;
        $durationMinutes = $this->durationMinutes($visit->started_at, $visit->ended_at);

        $row = [
            'ticket_id' => $ticket?->id,
            'visit_id' => $visit->id,
            'report_form_id' => $reportForm?->id,
            'date' => ($visit->started_at ?? $visit->ended_at)?->toISOString(),
            'customer' => $ticket?->customer ? [
                'id' => $ticket->customer->id,
                'name' => $ticket->customer->employee?->name,
                'organization' => $ticket->customer->organization?->name_en
                    ?? $ticket->customer->organization?->name_ar,
            ] : null,
            'device' => $ticket?->productSerial?->product?->name,
            'serial_no' => $ticket?->productSerial?->serial_number,
            'product_serial_id' => $ticket?->product_serial_id,
            'engineer' => $visit->engineer ? [
                'id' => $visit->engineer->id,
                'name' => $visit->engineer->employee?->name,
            ] : null,
            'branch' => $ticket?->assignedBranch ? [
                'id' => $ticket->assignedBranch->id,
                'name' => $ticket->assignedBranch->name,
            ] : null,
            'job_completed' => (bool) ($reportForm?->job_completed ?? false),
            'duration_minutes' => $durationMinutes,
            'duration' => $this->formatMinutes($durationMinutes),
        ];

        if ($withKitMaintenance) {
            $row['kit_maintenance'] = $reportForm?->getMaterialsSummary() ?? [];
        }

        return $row;
    }

    /**
     * Row for the Unaccomplished report (REPORT_FORM grain).
     *
     * @return array<string, mixed>
     */
    public function transformUnaccomplishedRow(TicketReportForm $form): array
    {
        $visit = $form->ticketVisit;
        $ticket = $visit?->ticket;

        return [
            'ticket_id' => $ticket?->id,
            'visit_id' => $visit?->id,
            'report_form_id' => $form->id,
            'date' => ($visit?->started_at ?? $form->created_at)?->toISOString(),
            'customer' => $ticket?->customer ? [
                'id' => $ticket->customer->id,
                'name' => $ticket->customer->employee?->name,
                'organization' => $ticket->customer->organization?->name_en
                    ?? $ticket->customer->organization?->name_ar,
            ] : null,
            'device' => $ticket?->productSerial?->product?->name,
            'serial_no' => $ticket?->productSerial?->serial_number,
            'engineer' => $visit?->engineer ? [
                'id' => $visit->engineer->id,
                'name' => $visit->engineer->employee?->name,
            ] : null,
            'branch' => $ticket?->assignedBranch ? [
                'id' => $ticket->assignedBranch->id,
                'name' => $ticket->assignedBranch->name,
            ] : null,
            'reason' => $form->action ?: 'N/A',
        ];
    }

    /**
     * Row for the Labor Hours report. Engineer/branch display names are
     * resolved from the preloaded maps to avoid N+1 queries.
     *
     * @param  array<int, Engineer>  $engineers
     * @param  array<int, Branch>  $branches
     * @return array<string, mixed>
     */
    public function transformLaborHoursRow(object $aggregate, array $engineers, array $branches, Carbon $from, Carbon $to): array
    {
        $engineer = $engineers[$aggregate->engineer_id] ?? null;
        $branch = $branches[$aggregate->assigned_branch_id] ?? null;
        $minutes = (int) $aggregate->total_minutes;

        return [
            'from_date' => $from->toDateString(),
            'to_date' => $to->toDateString(),
            'branch' => $branch ? ['id' => $branch->id, 'name' => $branch->name] : null,
            'engineer' => $engineer ? ['id' => $engineer->id, 'name' => $engineer->employee?->name] : null,
            'total_minutes' => $minutes,
            'total_working_hours' => $this->formatMinutes($minutes),
        ];
    }

    /**
     * Row for the Customer Devices report (PRODUCT_SERIAL grain).
     *
     * @return array<string, mixed>
     */
    public function transformCustomerDeviceRow(ProductSerial $serial): array
    {
        return [
            'product_serial_id' => $serial->id,
            'customer' => $serial->organization ? [
                'id' => $serial->organization->id,
                'name' => $serial->organization->name_en ?? $serial->organization->name_ar,
            ] : null,
            'device' => $serial->product?->name,
            'serial_no' => $serial->serial_number,
            'model' => $serial->product?->model,
            'manufacturer' => $serial->product?->manufacturer?->name_en
                ?? $serial->product?->manufacturer?->name_ar,
            'installation_date' => $serial->operating_date?->toDateString() ?? 'N/A',
        ];
    }

    /**
     * Row for the Customers Data report (BRANCH aggregate).
     *
     * @return array<string, mixed>
     */
    public function transformCustomersDataRow(Branch $branch): array
    {
        return [
            'branch_id' => $branch->id,
            'branch_name' => $branch->name,
            'customers_count' => (int) $branch->customers_count,
        ];
    }

    /**
     * Row for the branch customers export.
     *
     * @return array<string, mixed>
     */
    public function transformBranchCustomerRow(Customer $customer): array
    {
        return [
            'customer_id' => $customer->id,
            'name' => $customer->employee?->name,
            'email' => $customer->employee?->email,
            'organization' => $customer->organization?->name_en ?? $customer->organization?->name_ar,
            'type' => $customer->type,
            'is_active' => (bool) $customer->is_active,
            'created_at' => $customer->created_at?->toDateString(),
        ];
    }

    public function durationMinutes(?Carbon $startedAt, ?Carbon $endedAt): ?int
    {
        if (! $startedAt || ! $endedAt || $endedAt->lessThanOrEqualTo($startedAt)) {
            return null;
        }

        return (int) $startedAt->diffInMinutes($endedAt);
    }

    public function formatMinutes(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
    }
}
