<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Enum\VisitSourceEnum;
use App\Events\Api\TicketRequested;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketVisit;
use App\Support\BusinessTime;
use App\Trait\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PeriodicTicketService
{
    use ApiResponse;

    public function createPeriodicTicket(int $engineerId, int $customerId, int $productSerialId, array $additionalData = []): Ticket
    {
        return DB::transaction(function () use ($engineerId, $customerId, $productSerialId, $additionalData) {
            // Validate engineer
            $engineer = Engineer::findOrFail($engineerId);

            // Resolve vendor branch considering engineer context and customer branch location
            $serial = ProductSerial::with('branch')->findOrFail($productSerialId);
            $assignedBranchId = $serial->branch?->biolab_branch_id;

            // Check for existing incomplete tickets for this serial
            if (Ticket::where('product_serial_id', $productSerialId)
                ->where('status', TicketStatusEnum::INCOMPLETE)
                ->exists()) {
                throw new \InvalidArgumentException('Cannot create periodic ticket - another incomplete ticket exists for this equipment');
            }

            // Create ticket in need_signature status (periodic tickets start with report)
            $ticket = Ticket::create([
                'customer_id' => $customerId,
                'product_serial_id' => $productSerialId,
                'type' => TicketTypeEnum::PERIODIC,
                'status' => TicketStatusEnum::NEED_SIGNATURE,
                'priority' => $additionalData['priority'] ?? 'normal',
                'assigned_branch_id' => $assignedBranchId,
                'assigned_engineer_id' => $engineerId,
                'assigned_at' => now(),
                'accepted_at' => now(),
                'report_submitted_at' => now(),
                'notes' => $additionalData['notes'] ?? null,
            ]);

            // Create visit with report form
            $visit = TicketVisit::create([
                'ticket_id' => $ticket->id,
                'visit_no' => 1,
                'engineer_id' => $engineerId,
                'source' => VisitSourceEnum::PERIODIC,
                'started_at' => now(),
                'ended_at' => now(),
                'is_final' => true,
            ]);

            // Canonical materials from manual entry
            $materials = TicketReportForm::normalizeMaterials($additionalData['materials'] ?? []);

            // Create report form
            $visit->reportForm()->create([
                'job_completed' => $additionalData['job_completed'] ?? true,
                'instrument_working' => $additionalData['instrument_working'] ?? \App\Enum\InstrumentWorkingStatusEnum::WORKING,
                'work_summary' => $additionalData['description'] ?? null,
                'materials_used' => empty($materials) ? null : $materials,
                'alarm_code' => $additionalData['alarm_code'] ?? null,
                'alarm_description' => $additionalData['alarm_description'] ?? null,
                'action' => $additionalData['action'] ?? null,
                'note' => $additionalData['note'] ?? null,
                'received_by' => $additionalData['received_by'] ?? [],
            ]);

            // Generate PDF report. The rendered file is a caller-owned temp
            // file and this flow does not store it, so release it immediately.
            $generatedPdfPath = app(PdfReportService::class)->generateTicketReport($ticket, $visit);
            if (file_exists($generatedPdfPath)) {
                @unlink($generatedPdfPath);
            }

            // Load relations including customer for notification
            $ticket->load([
                'customer.employee',
                'productSerial.product',
                'assignedEngineer.employee',
                'assignedBranch',
                'visits.reportForm',
            ]);

            // Fire TicketRequested event to notify customer and dashboard users
            try {
                event(new TicketRequested($ticket, $ticket->customer));
            } catch (\Throwable $e) {
                Log::error('Failed to fire TicketRequested event for periodic ticket', [
                    'ticket_id' => $ticket->id ?? null,
                    'customer_id' => $ticket->customer->id ?? null,
                    'error' => $e->getMessage(),
                ]);
            }

            return $ticket;
        });
    }

    public function getCustomersForEngineer(int $engineerId)
    {
        $engineerCurrentBranch = Engineer::query()->findOrFail($engineerId)->currentBranch;

        if (! $engineerCurrentBranch) {
            return $this->validationApiResponse(
                statusMessage: 'not find current branch engineer',
                errors: 'Not Find Current Branch Engineer',
                status: 404
            );
        }

        $customers = Customer::query()->whereHas('branches', function ($query) use ($engineerCurrentBranch) {
            $query->where('biolab_branch_id', $engineerCurrentBranch->id);
        })
            ->where('customers.is_active', true)
            ->with([
                'branches' => function ($q) use ($engineerCurrentBranch) {
                    $q->select('branches.id', 'branches.biolab_branch_id', 'branches.name_ar', 'branches.name_en', 'branches.city_id')
                        ->where('biolab_branch_id', $engineerCurrentBranch->id)
                        ->with('city:id,name');
                },
                'organization:id,name_ar,name_en',
                'organization.media',
            ])
            ->join('organizations', 'organizations.id', '=', 'customers.organization_id')
            ->select('customers.id', 'customers.organization_id')
            ->selectSub(function ($q) {
                $q->from('employees')
                    ->select('name')
                    ->whereColumn('employees.employable_id', 'customers.id')
                    ->where('employees.employable_type', Customer::class);
            }, 'name')
            ->orderBy(str_starts_with(app()->getLocale(), 'ar') ? 'organizations.name_ar' : 'organizations.name_en')
            ->get();

        if ($customers->isEmpty()) {
            return $this->validationApiResponse(
                statusMessage: 'not find clients',
                errors: 'not find clients',
                status: 404
            );
        }

        $customers->each(function ($c) {
            $c->branches->each->makeHidden(['pivot']);
            $c->makeHidden(['organization']);
        });

        return $customers;
    }

    public function getProductSerialsForEngineer($branchId = null): Collection|JsonResponse
    {

        return ProductSerial::query()->where('branch_id', $branchId)
            ->with(['product', 'organization'])
            ->get();

    }

    public function getPeriodicTicketsForEngineer(int $engineerId, array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedBranch',
            'visits',
            'visits.media',
            'media',
        ])
            ->where('assigned_engineer_id', $engineerId)
            ->where('type', TicketTypeEnum::PERIODIC);

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (isset($filters['date_from'])) {
            $query->whereBusinessDateFrom('created_at', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereBusinessDateTo('created_at', $filters['date_to']);
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate($filters['per_page'] ?? 15);
    }

    protected function validateBranchAccess(Engineer $engineer, int $customerId, int $productSerialId): void
    {
        $branchIds = $engineer->branches()->pluck('branch_id');

        // Validate customer belongs to engineer's branch
        $customer = Customer::findOrFail($customerId);
        $customerBranchIds = $customer->branches()->pluck('branch_id');
        if (! $branchIds->intersect($customerBranchIds)->count()) {
            throw new \InvalidArgumentException('Customer does not belong to engineer\'s branch');
        }

        // Validate product serial belongs to engineer's branch
        $productSerial = ProductSerial::findOrFail($productSerialId);

        if (! $branchIds->contains($productSerial->branch_id)) {
            throw new \InvalidArgumentException('Product serial does not belong to engineer\'s branch');
        }

        // Validate customer and product serial belong to same organization
        if ($customer->organization_id !== $productSerial->organization_id) {
            throw new \InvalidArgumentException('Customer and product serial must belong to the same organization');
        }
    }

    public function schedulePeriodicMaintenance(int $engineerId, array $maintenanceData): array
    {
        $scheduledTickets = [];

        foreach ($maintenanceData as $data) {
            $ticket = $this->createPeriodicTicket(
                $engineerId,
                $data['customer_id'],
                $data['product_serial_id'],
                [
                    'priority' => $data['priority'] ?? 'normal',
                    // Engineers submit the appointment as Yemen wall-clock time.
                    // Anything without an explicit offset is interpreted as
                    // Asia/Aden and converted to the stored UTC instant.
                    'scheduled_for' => isset($data['scheduled_for'])
                        ? BusinessTime::parseLocal($data['scheduled_for'])
                        : now(),
                    'notes' => $data['notes'] ?? null,
                ]
            );

            $scheduledTickets[] = $ticket;
        }

        return $scheduledTickets;
    }

    public function getMaintenanceSchedule(int $engineerId, ?\DateTime $from = null, ?\DateTime $to = null): Collection
    {
        $from = $from ?? now();
        $to = $to ?? now()->addDays(30);

        return Ticket::with([
            'customer.employee',
            'productSerial.product',
            'visits',
        ])
            ->where('assigned_engineer_id', $engineerId)
            ->where('type', TicketTypeEnum::PERIODIC)
            ->whereHas('visits', function ($query) use ($from, $to) {
                $query->whereBetween('scheduled_for', [$from, $to]);
            })
            ->orderBy('created_at', 'asc')
            ->get();
    }
}
