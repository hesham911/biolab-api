<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Events\TicketAssigned;
use App\Events\TicketStatusChanged;
use App\Events\TicketTransferred;
use App\Models\Branch;
use App\Models\Engineer;
use App\Models\Ticket;
use App\Models\TicketTransfer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketAssignmentService
{
    public function assignTicket(Ticket $ticket, int $engineerId, User $assignedBy): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId, $assignedBy) {
            // Validate that engineer belongs to the branch
            $engineer = Engineer::findOrFail($engineerId);
            //            if (!$engineer->branches()->where('branch_id', $branchId)->exists()) {
            //                throw new \InvalidArgumentException('Engineer does not belong to the specified branch');
            //            }

            // Capture old status before assignment (for status_changed notifications)
            $oldStatus = $ticket->status?->value ?? null;

            // Update ticket assignment
            $ticket->update([
                'assigned_engineer_id' => $engineerId,
                'status' => TicketStatusEnum::ASSIGN,
                'assigned_at' => now(),
            ]);

            // Refresh ticket instance after update
            $ticket->refresh();

            // Fire event for assignment-specific notifications (engineer, etc.)
            event(new TicketAssigned($ticket, $assignedBy));

            // Also fire a generic status change event for dashboard users (Pusher, sounds, etc.)
            if ($oldStatus !== null) {
                event(new TicketStatusChanged($ticket, $oldStatus, TicketStatusEnum::ASSIGN->value));
            }

            return $ticket;
        });
    }

    public function transferTicket(Ticket $ticket, int $toBranchId, string $reason, User $transferredBy): Ticket
    {
        return DB::transaction(function () use ($ticket, $toBranchId, $reason, $transferredBy) {
            $fromBranchId = $ticket->assigned_branch_id;

            // Validate target branch
            $toBranch = Branch::findOrFail($toBranchId);

            // Create transfer record
            TicketTransfer::create([
                'ticket_id' => $ticket->id,
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'reason' => $reason,
                'transferred_by' => $transferredBy->id,
            ]);

            // Update ticket
            $ticket->update([
                'assigned_branch_id' => $toBranchId,
                'assigned_engineer_id' => null, // Reset engineer assignment
                'status' => TicketStatusEnum::ASSIGN,
                'transferred_at' => now(),
            ]);

            // Fire event for notifications
            event(new TicketTransferred($ticket, $fromBranchId, $toBranchId, $transferredBy));

            return $ticket->fresh();
        });
    }

    public function getAvailableEngineersForBranch(int $branchId, ?Ticket $ticket = null): \Illuminate\Database\Eloquent\Collection
    {
        $query = Engineer::whereHas('branches', function ($query) use ($branchId) {
            $query->where('branch_id', $branchId)
                ->where('is_available', true); // Only available engineers in this branch
        })
            ->where('is_active', true);

        // Exclude engineers who previously rejected or transferred this ticket
        if ($ticket) {
            $excludedEngineers = $ticket->actions()
                ->whereIn('type', ['reject', 'transfer'])
                ->whereNotNull('engineer_id')
                ->pluck('engineer_id')
                ->unique();

            if ($excludedEngineers->isNotEmpty()) {
                $query->whereNotIn('id', $excludedEngineers);
            }
        }

        return $query->with(['employee'])
            ->get()
            ->map(function (Engineer $engineer) {
                // Attach a flat 'name' for frontend selects
                $engineer->setAttribute('name', $engineer->employee->name ?? null);

                return $engineer;
            });
    }

    public function getBranchesForCustomer(int $customerId): \Illuminate\Database\Eloquent\Collection
    {
        return Branch::whereHas('customers', function ($query) use ($customerId) {
            $query->where('customer_id', $customerId);
        })
            ->where('is_active', true)
            ->get();
    }

    public function getTicketsForBranch(int $branchId, array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'clientRequestDetails',
        ])
            ->where('assigned_branch_id', $branchId);

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (isset($filters['engineer_id'])) {
            $query->where('assigned_engineer_id', $filters['engineer_id']);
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

    public function getTicketsForEngineer(int $engineerId, array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedBranch',
            'clientRequestDetails',
        ])
            ->where('assigned_engineer_id', $engineerId);

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate($filters['per_page'] ?? 15);
    }
}
