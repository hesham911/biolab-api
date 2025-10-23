<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Models\Branch;
use App\Models\Engineer;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MetricsService
{
    public function getTicketMetrics(array $filters = []): array
    {
        $query = Ticket::query();

        // Apply filters
        if (isset($filters['branch_id'])) {
            $query->where('assigned_branch_id', $filters['branch_id']);
        }

        if (isset($filters['engineer_id'])) {
            $query->where('assigned_engineer_id', $filters['engineer_id']);
        }

        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $tickets = $query->get();

        return [
            'total_tickets' => $tickets->count(),
            'completed_tickets' => $tickets->where('status', TicketStatusEnum::COMPLETE)->count(),
            'pending_tickets' => $tickets->whereIn('status', [
                TicketStatusEnum::REQUESTED,
                TicketStatusEnum::ASSIGN,
                TicketStatusEnum::ACCEPT,
                TicketStatusEnum::NEED_SIGNATURE,
                TicketStatusEnum::INCOMPLETE,
            ])->count(),
            'rejected_tickets' => $tickets->where('status', TicketStatusEnum::REJECT)->count(),
            'cancelled_tickets' => $tickets->where('archived_at', '!=', null)->count(), // Cancelled are archived
            'mttr_minutes' => $this->calculateMTTR($tickets),
            'mttr_hours' => $this->calculateMTTR($tickets, 'hours'),
            'response_time_minutes' => $this->calculateResponseTime($tickets),
            'completion_rate' => $this->calculateCompletionRate($tickets),
            'rejection_rate' => $this->calculateRejectionRate($tickets),
        ];
    }

    public function getEngineerMetrics(int $engineerId, array $filters = []): array
    {
        $query = Ticket::where('assigned_engineer_id', $engineerId);

        // Apply filters
        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $tickets = $query->get();

        return [
            'assigned_tickets' => $tickets->count(),
            'completed_tickets' => $tickets->where('status', TicketStatusEnum::COMPLETE)->count(),
            'rejected_tickets' => $tickets->where('status', TicketStatusEnum::REJECT)->count(),
            'average_acceptance_time_minutes' => $this->calculateAverageAcceptanceTime($tickets),
            'average_completion_time_minutes' => $this->calculateAverageCompletionTime($tickets),
            'completion_rate' => $this->calculateCompletionRate($tickets),
            'rejection_rate' => $this->calculateRejectionRate($tickets),
        ];
    }

    public function getBranchMetrics(int $branchId, array $filters = []): array
    {
        $query = Ticket::where('assigned_branch_id', $branchId);

        // Apply filters
        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $tickets = $query->get();

        return [
            'total_tickets' => $tickets->count(),
            'completed_tickets' => $tickets->where('status', TicketStatusEnum::COMPLETE)->count(),
            'pending_tickets' => $tickets->whereIn('status', [
                TicketStatusEnum::REQUESTED,
                TicketStatusEnum::ASSIGN,
                TicketStatusEnum::ACCEPT,
                TicketStatusEnum::NEED_SIGNATURE,
                TicketStatusEnum::INCOMPLETE,
            ])->count(),
            'mttr_minutes' => $this->calculateMTTR($tickets),
            'mttr_hours' => $this->calculateMTTR($tickets, 'hours'),
            'completion_rate' => $this->calculateCompletionRate($tickets),
            'engineer_performance' => $this->getEngineerPerformanceForBranch($branchId, $filters),
        ];
    }

    public function getEquipmentMetrics(int $productSerialId): array
    {
        $tickets = Ticket::where('product_serial_id', $productSerialId)->get();
        $equipmentHistory = \App\Models\EquipmentHistoryCache::where('product_serial_id', $productSerialId)->first();

        return [
            'total_tickets' => $tickets->count(),
            'completed_tickets' => $tickets->where('status', TicketStatusEnum::COMPLETE)->count(),
            'last_maintenance_date' => $equipmentHistory?->last_completed_at,
            'total_visits' => $equipmentHistory?->total_visits ?? 0,
            'mttr_minutes' => $equipmentHistory?->mttr_minutes,
            'mttr_hours' => $equipmentHistory?->getMttrInHours(),
            'mtbf_days' => $equipmentHistory?->mtbf_days,
            'maintenance_frequency' => $this->calculateMaintenanceFrequency($tickets),
        ];
    }

    public function getDashboardMetrics(array $filters = []): array
    {
        $query = Ticket::query();

        // Apply filters
        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $tickets = $query->get();

        return [
            'overview' => $this->getTicketMetrics($filters),
            'status_distribution' => $this->getStatusDistribution($tickets),
            'priority_distribution' => $this->getPriorityDistribution($tickets),
            'type_distribution' => $this->getTypeDistribution($tickets),
            'trends' => $this->getTrends($filters),
            'top_performing_engineers' => $this->getTopPerformingEngineers($filters),
            'equipment_requiring_attention' => $this->getEquipmentRequiringAttention($filters),
        ];
    }

    protected function calculateMTTR($tickets, string $unit = 'minutes'): ?float
    {
        $completedTickets = $tickets->where('status', TicketStatusEnum::COMPLETE)
            ->whereNotNull('requested_at')
            ->whereNotNull('completed_at');

        if ($completedTickets->isEmpty()) {
            return null;
        }

        $totalTime = $completedTickets->sum(function ($ticket) {
            return $ticket->requested_at->diffInMinutes($ticket->completed_at);
        });

        $averageMinutes = $totalTime / $completedTickets->count();

        return $unit === 'hours' ? round($averageMinutes / 60, 2) : round($averageMinutes, 2);
    }

    protected function calculateResponseTime($tickets): ?float
    {
        $assignedTickets = $tickets->whereNotNull('assigned_at')
            ->whereNotNull('requested_at');

        if ($assignedTickets->isEmpty()) {
            return null;
        }

        $totalTime = $assignedTickets->sum(function ($ticket) {
            return $ticket->requested_at->diffInMinutes($ticket->assigned_at);
        });

        return round($totalTime / $assignedTickets->count(), 2);
    }

    protected function calculateCompletionRate($tickets): float
    {
        if ($tickets->isEmpty()) {
            return 0;
        }

        $completed = $tickets->where('status', TicketStatusEnum::COMPLETE)->count();
        return round(($completed / $tickets->count()) * 100, 2);
    }

    protected function calculateRejectionRate($tickets): float
    {
        if ($tickets->isEmpty()) {
            return 0;
        }

        $rejected = $tickets->where('status', TicketStatusEnum::REJECT)->count();
        return round(($rejected / $tickets->count()) * 100, 2);
    }

    protected function calculateAverageAcceptanceTime($tickets): ?float
    {
        $acceptedTickets = $tickets->whereNotNull('assigned_at')
            ->whereNotNull('accepted_at');

        if ($acceptedTickets->isEmpty()) {
            return null;
        }

        $totalTime = $acceptedTickets->sum(function ($ticket) {
            return $ticket->assigned_at->diffInMinutes($ticket->accepted_at);
        });

        return round($totalTime / $acceptedTickets->count(), 2);
    }

    protected function calculateAverageCompletionTime($tickets): ?float
    {
        $completedTickets = $tickets->whereNotNull('accepted_at')
            ->whereNotNull('completed_at');

        if ($completedTickets->isEmpty()) {
            return null;
        }

        $totalTime = $completedTickets->sum(function ($ticket) {
            return $ticket->accepted_at->diffInMinutes($ticket->completed_at);
        });

        return round($totalTime / $completedTickets->count(), 2);
    }

    protected function calculateMaintenanceFrequency($tickets): ?float
    {
        $completedTickets = $tickets->where('status', TicketStatusEnum::COMPLETE)
            ->sortBy('completed_at');

        if ($completedTickets->count() < 2) {
            return null;
        }

        $firstTicket = $completedTickets->first();
        $lastTicket = $completedTickets->last();

        $totalDays = $firstTicket->completed_at->diffInDays($lastTicket->completed_at);
        $totalTickets = $completedTickets->count() - 1;

        return round($totalDays / $totalTickets, 2);
    }

    protected function getStatusDistribution($tickets): array
    {
        return $tickets->groupBy('status')
            ->map(function ($group) {
                return $group->count();
            })
            ->toArray();
    }

    protected function getPriorityDistribution($tickets): array
    {
        return $tickets->groupBy('priority')
            ->map(function ($group) {
                return $group->count();
            })
            ->toArray();
    }

    protected function getTypeDistribution($tickets): array
    {
        return $tickets->groupBy('type')
            ->map(function ($group) {
                return $group->count();
            })
            ->toArray();
    }

    protected function getTrends(array $filters): array
    {
        // Implementation for trend analysis
        return [
            'tickets_over_time' => [],
            'completion_rate_trend' => [],
            'mttr_trend' => [],
        ];
    }

    protected function getTopPerformingEngineers(array $filters): array
    {
        // Implementation for top performing engineers
        return [];
    }

    protected function getEquipmentRequiringAttention(array $filters): array
    {
        // Implementation for equipment requiring attention
        return [];
    }

    protected function getEngineerPerformanceForBranch(int $branchId, array $filters): array
    {
        $engineers = Engineer::whereHas('branches', function ($query) use ($branchId) {
            $query->where('branch_id', $branchId);
        })->get();

        return $engineers->map(function ($engineer) use ($filters) {
            return [
                'engineer_id' => $engineer->id,
                'name' => $engineer->employee->user->name ?? 'Unknown',
                'metrics' => $this->getEngineerMetrics($engineer->id, $filters),
            ];
        })->toArray();
    }
}
