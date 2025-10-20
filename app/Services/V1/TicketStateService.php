<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Events\TicketStatusChanged;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketStatusLog;
use App\Models\TicketVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TicketStateService
{
    /**
     * Valid state transitions map
     */
    private const ALLOWED_TRANSITIONS = [
        TicketStatusEnum::REQUESTED->value => [
            TicketStatusEnum::QUEUED->value,
            TicketStatusEnum::ASSIGNED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::QUEUED->value => [
            TicketStatusEnum::ASSIGNED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::ASSIGNED->value => [
            TicketStatusEnum::ACCEPTED->value,
            TicketStatusEnum::REJECTED->value,
            TicketStatusEnum::QUEUED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::ACCEPTED->value => [
            TicketStatusEnum::IN_VISIT->value,
            TicketStatusEnum::AWAITING_SPARES->value,
            TicketStatusEnum::REVISIT_REQUIRED->value,
            TicketStatusEnum::COMPLETED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::IN_VISIT->value => [
            TicketStatusEnum::ACCEPTED->value,
            TicketStatusEnum::AWAITING_SPARES->value,
            TicketStatusEnum::REVISIT_REQUIRED->value,
            TicketStatusEnum::COMPLETED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::AWAITING_SPARES->value => [
            TicketStatusEnum::IN_VISIT->value,
            TicketStatusEnum::REVISIT_REQUIRED->value,
            TicketStatusEnum::COMPLETED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::REVISIT_REQUIRED->value => [
            TicketStatusEnum::IN_VISIT->value,
            TicketStatusEnum::COMPLETED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
        TicketStatusEnum::REJECTED->value => [
            TicketStatusEnum::QUEUED->value,
            TicketStatusEnum::CANCELLED->value,
        ],
    ];

    /**
     * Transition ticket to a new status with validation and logging
     */
    public function transition(
        Ticket $ticket,
        TicketStatusEnum $newStatus,
        ?User $actor = null
    ): Ticket {
        return DB::transaction(function () use ($ticket, $newStatus, $actor) {
            $oldStatus = $ticket->status;

            // Validate transition
            if (!$this->isTransitionAllowed($oldStatus, $newStatus)) {
                throw new \InvalidArgumentException(
                    "Invalid transition from {$oldStatus->value} to {$newStatus->value}"
                );
            }

            // Update ticket status
            $ticket->status = $newStatus;
            
            // Set timestamp based on status
            $this->setStatusTimestamp($ticket, $newStatus);
            
            $ticket->save();

            // Log the transition
            $this->logTransition($ticket, $oldStatus, $newStatus, $actor);

            // Broadcast status change event
            event(new TicketStatusChanged($ticket, $oldStatus->value, $newStatus->value));

            return $ticket->fresh();
        });
    }

    /**
     * Handle accept action - engineer accepts assigned ticket
     */
    public function onAccept(Ticket $ticket, int $engineerId, ?User $actor = null): Ticket
    {
        if ($ticket->assigned_engineer_id !== $engineerId) {
            throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
        }

        if (!$ticket->canBeAccepted()) {
            throw new \InvalidArgumentException('Ticket cannot be accepted in current status');
        }

        return $this->transition($ticket, TicketStatusEnum::ACCEPTED, $actor);
    }

    /**
     * Handle start visit action
     */
    public function onStartVisit(Ticket $ticket, TicketVisit $visit, ?User $actor = null): Ticket
    {
        // Only transition to IN_VISIT if currently ACCEPTED or REVISIT_REQUIRED
        if (in_array($ticket->status, [TicketStatusEnum::ACCEPTED, TicketStatusEnum::REVISIT_REQUIRED])) {
            return $this->transition($ticket, TicketStatusEnum::IN_VISIT, $actor);
        }

        return $ticket;
    }

    /**
     * Handle finish visit action - compute next status based on report flags
     */
    public function onFinishVisit(
        Ticket $ticket,
        TicketVisit $visit,
        TicketReportForm $report,
        ?User $actor = null
    ): Ticket {
        return DB::transaction(function () use ($ticket, $visit, $report, $actor) {
            // Determine next status based on report flags
            $nextStatus = $this->computeNextStatusFromReport($report, $visit);

            // Transition to computed status
            $this->transition($ticket, $nextStatus, $actor);

            // Set additional timestamps
            if ($nextStatus === TicketStatusEnum::COMPLETED) {
                $ticket->update([
                    'report_submitted_at' => now(),
                    'completed_at' => now(),
                ]);
            } elseif (!$ticket->report_submitted_at) {
                $ticket->update(['report_submitted_at' => now()]);
            }

            return $ticket->fresh();
        });
    }

    /**
     * Compute next status based on report flags
     */
    private function computeNextStatusFromReport(TicketReportForm $report, TicketVisit $visit): TicketStatusEnum
    {
        // Priority order: awaiting_spares > revisit_required > completed
        if ($report->awaiting_spares) {
            return TicketStatusEnum::AWAITING_SPARES;
        }

        if ($report->revisit_required) {
            return TicketStatusEnum::REVISIT_REQUIRED;
        }

        // If job is completed and this is the final visit, mark as completed
        if ($report->job_completed && $visit->is_final) {
            return TicketStatusEnum::COMPLETED;
        }

        // Default: return to ACCEPTED
        return TicketStatusEnum::ACCEPTED;
    }

    /**
     * Check if a transition is allowed
     */
    private function isTransitionAllowed(TicketStatusEnum $from, TicketStatusEnum $to): bool
    {
        // Same status is always allowed (no-op)
        if ($from === $to) {
            return true;
        }

        $allowedNextStates = self::ALLOWED_TRANSITIONS[$from->value] ?? [];
        return in_array($to->value, $allowedNextStates);
    }

    /**
     * Set appropriate timestamp field when transitioning to a status
     */
    private function setStatusTimestamp(Ticket $ticket, TicketStatusEnum $status): void
    {
        $now = now();

        match ($status) {
            TicketStatusEnum::REQUESTED => $ticket->requested_at = $ticket->requested_at ?? $now,
            TicketStatusEnum::QUEUED => $ticket->queued_at = $now,
            TicketStatusEnum::ASSIGNED => $ticket->assigned_at = $now,
            TicketStatusEnum::ACCEPTED => $ticket->accepted_at = $now,
            TicketStatusEnum::REJECTED => $ticket->rejected_at = $now,
            TicketStatusEnum::COMPLETED => $ticket->completed_at = $now,
            default => null,
        };
    }

    /**
     * Log status transition
     */
    private function logTransition(
        Ticket $ticket,
        TicketStatusEnum $oldStatus,
        TicketStatusEnum $newStatus,
        ?User $actor
    ): void {
        TicketStatusLog::create([
            'ticket_id' => $ticket->id,
            'old_status' => $oldStatus->value,
            'new_status' => $newStatus->value,
            'changed_by_user_id' => $actor?->id,
            'changed_at' => now(),
        ]);
    }
}

