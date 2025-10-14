<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Enum\VisitSourceEnum;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\VendorBranchResolver;
use Illuminate\Support\Facades\DB;

class PeriodicTicketService
{
    public function createPeriodicTicket(int $engineerId, int $customerId, int $productSerialId, array $additionalData = []): Ticket
    {
        return DB::transaction(function () use ($engineerId, $customerId, $productSerialId, $additionalData) {
            // Validate engineer
            $engineer = Engineer::findOrFail($engineerId);
            
            // Validate customer and product serial belong to engineer's branch
            $this->validateBranchAccess($engineer, $customerId, $productSerialId);

            // Resolve vendor branch considering engineer context and customer branch location
            $resolver = app(VendorBranchResolver::class);
            $serial = ProductSerial::with('branch')->findOrFail($productSerialId);
            $vendorBranch = $resolver->resolveForPeriodic($engineer, $serial->branch);

            // Create ticket
            $ticket = Ticket::create([
                'customer_id' => $customerId,
                'product_serial_id' => $productSerialId,
                'type' => TicketTypeEnum::PERIODIC,
                'status' => TicketStatusEnum::ASSIGNED,
                'priority' => $additionalData['priority'] ?? 'normal',
                'assigned_branch_id' => $vendorBranch?->id,
                'assigned_engineer_id' => $engineerId,
                'assigned_at' => now(),
                'notes' => $additionalData['notes'] ?? null,
            ]);

            // Create initial visit
            TicketVisit::create([
                'ticket_id' => $ticket->id,
                'visit_no' => 1,
                'engineer_id' => $engineerId,
                'source' => VisitSourceEnum::PERIODIC,
                'scheduled_for' => $additionalData['scheduled_for'] ?? now(),
            ]);

            return $ticket->load([
                'customer.employee.user',
                'productSerial.product',
                'assignedEngineer.employee.user',
                'assignedBranch'
            ]);
        });
    }

    public function getCustomersForEngineer(int $engineerId): \Illuminate\Database\Eloquent\Collection
    {
        $engineer = Engineer::findOrFail($engineerId);
        $branchIds = $engineer->branches()->pluck('branch_id');

        return Customer::whereHas('branches', function ($query) use ($branchIds) {
            $query->whereIn('branch_id', $branchIds);
        })
        ->where('is_active', true)
        ->with(['employee.user'])
        ->get();
    }

    public function getProductSerialsForEngineer(int $engineerId, ?int $customerId = null): \Illuminate\Database\Eloquent\Collection
    {
        $engineer = Engineer::findOrFail($engineerId);
        $branchIds = $engineer->branches()->pluck('branch_id');

        $query = ProductSerial::whereIn('branch_id', $branchIds)
            ->where('status', 'working'); // Only working equipment

        if ($customerId) {
            // Filter by customer's organization
            $customer = Customer::findOrFail($customerId);
            $query->where('organization_id', $customer->organization_id);
        }

        return $query->with(['product', 'organization'])
            ->get();
    }

    public function getPeriodicTicketsForEngineer(int $engineerId, array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = Ticket::with([
            'customer.employee.user',
            'productSerial.product',
            'assignedBranch',
            'visits'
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
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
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
        
        if (!$branchIds->intersect($customerBranchIds)->count()) {
            throw new \InvalidArgumentException('Customer does not belong to engineer\'s branch');
        }

        // Validate product serial belongs to engineer's branch
        $productSerial = ProductSerial::findOrFail($productSerialId);
        
        if (!$branchIds->contains($productSerial->branch_id)) {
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
                    'scheduled_for' => $data['scheduled_for'] ?? now(),
                    'notes' => $data['notes'] ?? null,
                ]
            );

            $scheduledTickets[] = $ticket;
        }

        return $scheduledTickets;
    }

    public function getMaintenanceSchedule(int $engineerId, ?\DateTime $from = null, ?\DateTime $to = null): \Illuminate\Database\Eloquent\Collection
    {
        $from = $from ?? now();
        $to = $to ?? now()->addDays(30);

        return Ticket::with([
            'customer.employee.user',
            'productSerial.product',
            'visits'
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
