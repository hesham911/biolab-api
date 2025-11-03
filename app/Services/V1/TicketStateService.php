<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Events\TicketStatusChanged;
use App\Models\Employee;
use App\Models\Engineer;
use App\Models\Ticket;
use App\Models\TicketAction;
use App\Models\TicketReportForm;
use App\Models\TicketTimeline;
use App\Models\TicketVisit;
use App\Models\User;
use App\Trait\ApiResponse;
use Illuminate\Support\Facades\DB;

class TicketStateService
{
    use ApiResponse;
    /**
     * Valid state transitions map
     */
    private const ALLOWED_TRANSITIONS = [
        TicketStatusEnum::REQUESTED->value => [
            TicketStatusEnum::ASSIGN->value,
        ],
        TicketStatusEnum::ASSIGN->value => [
            TicketStatusEnum::ACCEPT->value,
            TicketStatusEnum::REJECT->value,
        ],
        TicketStatusEnum::ACCEPT->value => [
            TicketStatusEnum::TRANSFER->value,
            TicketStatusEnum::NEED_SIGNATURE->value,
        ],
        TicketStatusEnum::NEED_SIGNATURE->value => [
            TicketStatusEnum::COMPLETE->value,
            TicketStatusEnum::INCOMPLETE->value,
        ],
        TicketStatusEnum::INCOMPLETE->value => [
            TicketStatusEnum::NEED_SIGNATURE->value,
            TicketStatusEnum::TRANSFER->value,
        ],
        TicketStatusEnum::REJECT->value => [
            TicketStatusEnum::ASSIGN->value,
        ],
        TicketStatusEnum::TRANSFER->value => [
            TicketStatusEnum::ASSIGN->value,
        ],
    ];

    /**
     * Transition ticket to a new status with validation and logging
     */
    public function transition(
        Ticket $ticket,
        TicketStatusEnum $newStatus,
        $actor = null,
        ?string $notes = null
    ): Ticket {
        return DB::transaction(function () use ($ticket, $newStatus, $actor, $notes) {
            $oldStatus = $ticket->status;

            // Validate transition
            if (!$this->isTransitionAllowed($oldStatus, $newStatus)) {

                return $this->validationApiResponse(
                    'fail',
                    "Invalid transition from {$oldStatus->value} to {$newStatus->value}",
                    402
                );
            }

            // Check incomplete guard
            if ($newStatus === TicketStatusEnum::INCOMPLETE && $ticket->hasAnotherIncompleteForSerial()) {
                throw new \InvalidArgumentException(
                    'Another incomplete ticket already exists for this equipment'
                );
            }

            // Update ticket status
            $ticket->status = $newStatus;
            
            // Set timestamp based on status
            $this->setStatusTimestamp($ticket, $newStatus);
            
            $ticket->save();

            // Log the transition in timeline
            $this->logTransition($ticket, $oldStatus, $newStatus, $actor, $notes);

            // Broadcast status change event
            event(new TicketStatusChanged($ticket, $oldStatus->value, $newStatus->value));

            return $ticket->fresh();
        });
    }

    /**
     * Handle accept action - engineer accepts assigned ticket
     */
    public function onAccept(Ticket $ticket, int $engineerId, $actor = null): Ticket
    {
        if ($ticket->assigned_engineer_id !== $engineerId) {
            throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
        }

        if (!$ticket->canBeAccepted()) {
            throw new \InvalidArgumentException('Ticket cannot be accepted in current status');
        }

        return $this->transition($ticket, TicketStatusEnum::ACCEPT, $actor);
    }

    /**
     * Handle reject action - engineer rejects assigned ticket
     */
    public function onReject(Ticket $ticket, int $engineerId, string $reason, $actor = null): Ticket
    {
        if ($ticket->assigned_engineer_id !== $engineerId) {
            throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
        }

        if (!$ticket->canBeRejected()) {
            throw new \InvalidArgumentException('Ticket cannot be rejected in current status');
        }

        return DB::transaction(function () use ($ticket, $engineerId, $reason, $actor) {
            // Get user_id from actor or engineer_id
            $userId = $this->getUserIdFromActor($actor, $engineerId);

            // Create reject action record
            TicketAction::create([
                'ticket_id' => $ticket->id,
                'type' => 'reject',
                'reason' => $reason,
                'created_by' => $userId,
                'engineer_id' => $engineerId,
                'created_at' => now()
            ]);

            // Transition to rejected
            return $this->transition($ticket, TicketStatusEnum::REJECT, $actor, $reason);
        });
    }

    /**
     * Handle transfer action - engineer transfers ticket back to dashboard
     */
    public function onTransfer(Ticket $ticket, int $engineerId, string $reason, $actor = null): Ticket
    {
        if ($ticket->assigned_engineer_id !== $engineerId) {
            throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
        }

        if (!$ticket->canBeTransferred()) {
            throw new \InvalidArgumentException('Ticket cannot be transferred in current status');
        }

        return DB::transaction(function () use ($ticket, $engineerId, $reason, $actor) {
            // Close any open visit if exists
            $openVisit = $ticket->getOpenVisit();
            if ($openVisit) {
                $openVisit->update([
                    'ended_at' => now(),
                    'is_transfer' => true,
                ]);
            }

            // Get user_id from actor or engineer_id
            $userId = $this->getUserIdFromActor($actor, $engineerId);

            // Create transfer action record
            TicketAction::create([
                'ticket_id' => $ticket->id,
                'type' => 'transfer',
                'reason' => $reason,
                'created_by' => $userId,
                'engineer_id' => $engineerId,
                'created_at' => now()
            ]);

            // Clear engineer assignment
            $ticket->assigned_engineer_id = null;
            $ticket->save();

            // Transition to transferred
            return $this->transition($ticket, TicketStatusEnum::TRANSFER, $actor, $reason);
        });
    }

    /**
     * Handle finish visit action - always transitions to need_signature
     */
    public function onFinishVisit(
        Ticket $ticket,
        TicketVisit $visit,
        TicketReportForm $report,
        $actor = null
    ): Ticket {
        return DB::transaction(function () use ($ticket, $visit, $report, $actor) {
            // Set report submitted timestamp
            if (!$ticket->report_submitted_at) {
                $ticket->update(['report_submitted_at' => now()]);
            }

            // Always transition to need_signature after report submission
            return $this->transition($ticket, TicketStatusEnum::NEED_SIGNATURE, $actor);
        });
    }

    /**
     * Handle signature added - transitions to complete/incomplete based on job_completed
     */
    public function onSignatureAdded(
        Ticket $ticket,
        TicketVisit $visit,
        TicketReportForm $report,
        $actor = null
    ): Ticket {
        return DB::transaction(function () use ($ticket, $visit, $report, $actor) {
            // Determine next status based on job completion
            $nextStatus = $report->job_completed
                ? TicketStatusEnum::COMPLETE
                : TicketStatusEnum::INCOMPLETE;

            // For incomplete, check guard
            if ($nextStatus === TicketStatusEnum::INCOMPLETE && $ticket->hasAnotherIncompleteForSerial()) {
                throw new \InvalidArgumentException(
                    'Another incomplete ticket already exists for this equipment'
                );
            }

            // Set completed timestamp if applicable
            if ($nextStatus === TicketStatusEnum::COMPLETE) {
                $ticket->completed_at = now();
                $ticket->save();
            }
            
            // Finish ticket visit - mark as final only if completed
            $isFinal = $nextStatus === TicketStatusEnum::COMPLETE 
                && !$report->revisit_required 
                && !$report->awaiting_spares;
            
            $visit->update([
                'ended_at' => now(),
                'is_final' => $isFinal,
            ]);

            return $this->transition($ticket, $nextStatus, $actor);
        });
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
            TicketStatusEnum::ASSIGN => $ticket->assigned_at = $now,
            TicketStatusEnum::ACCEPT => $ticket->accepted_at = $now,
            TicketStatusEnum::REJECT => $ticket->rejected_at = $now,
            TicketStatusEnum::TRANSFER => $ticket->transferred_at = $now,
            TicketStatusEnum::NEED_SIGNATURE => $ticket->report_submitted_at = $ticket->report_submitted_at ?? $now,
            TicketStatusEnum::COMPLETE => $ticket->completed_at = $now,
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
        $actor,
        ?string $notes = null
    ): void {
        TicketTimeline::create([
            'ticket_id' => $ticket->id,
            'status_from' => $oldStatus->value,
            'status_to' => $newStatus->value,
            'action_by_type' => $actor ? get_class($actor) : null,
            'action_by_id' => $actor?->id,
            'notes' => $notes,
            'created_at' => now(),
        ]);
    }

    /**
     * Get user_id from actor or engineer_id
     * 
     * Since ticket_actions.created_by references users.id (not engineers.id or employees.id),
     * we need to get the user_id from the actor or engineer's employee record.
     * 
     * @param mixed $actor The actor (User or Employee instance, or null)
     * @param int $engineerId The engineer ID as fallback
     * @return int The user ID to use for created_by
     */
    private function getUserIdFromActor($actor, int $engineerId): int
    {
        // If actor is provided
        if ($actor) {
            // If actor is a User, use its ID directly
            if ($actor instanceof User) {
                return $actor->id;
            }
            
            // If actor is an Employee, check if employee.id exists in users table
            if ($actor instanceof Employee) {
                $user = User::find($actor->id);
                if ($user) {
                    return $user->id;
                }
            }
        }

        // Fallback: get user_id from engineer_id
        return $this->getUserIdFromEngineerId($engineerId);
    }

    /**
     * Get user_id from engineer_id
     * 
     * Since ticket_actions.created_by references users.id (not engineers.id),
     * we need to get the user_id from the engineer's employee record.
     * If employee.id exists in users table, use it; otherwise fallback to first user.
     */
    private function getUserIdFromEngineerId(int $engineerId): int
    {
        $engineer = Engineer::with('employee')->find($engineerId);
        
        if ($engineer && $engineer->employee) {
            $employeeId = $engineer->employee->id;
            
            // Check if employee.id exists in users table
            $user = User::find($employeeId);
            if ($user) {
                return $user->id;
            }
        }

        // Fallback to first available user
        $firstUser = User::orderBy('id')->first();
        if ($firstUser) {
            return $firstUser->id;
        }

        // Last resort: return 1 (should exist as admin)
        return 1;
    }
}

