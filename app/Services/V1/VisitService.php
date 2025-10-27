<?php

namespace App\Services\V1;

use App\Enum\VisitSourceEnum;
use App\Models\Engineer;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class VisitService
{
    public function __construct(
        private TicketStateService $stateService
    ) {
    }

    /**
     * Assert that ticket has no open visit
     * 
     * @throws \InvalidArgumentException
     */
    public function assertNoOpenVisit(Ticket $ticket): void
    {
        if ($ticket->hasOpenVisit()) {
            throw new \InvalidArgumentException(
                'Ticket already has an open visit. Please finish or close the current visit before creating a new one.'
            );
        }
    }

    /**
     * Get the open visit for a ticket
     */
    public function getOpenVisit(Ticket $ticket): ?TicketVisit
    {
        return $ticket->getOpenVisit();
    }

    /**
     * Create a new revisit for a ticket
     */
    public function createRevisit(
        Ticket $ticket,
        Engineer $engineer,
        ?User $actor = null
    ): TicketVisit {
        return DB::transaction(function () use ($ticket, $engineer, $actor) {
            // Ensure no open visit exists
            $this->assertNoOpenVisit($ticket);

            // Get the next visit number
            $nextVisitNo = $this->getNextVisitNumber($ticket);

            // Create the revisit
            $visit = TicketVisit::create([
                'ticket_id' => $ticket->id,
                'visit_no' => $nextVisitNo,
                'engineer_id' => $engineer->id,
                'source' => VisitSourceEnum::REVISIT,
                'started_at' => now(),
                'ended_at' => null,
                'is_final' => false,
            ]);

            // Transition ticket state to IN_VISIT
            //$this->stateService->onStartVisit($ticket, $visit, $actor);

            return $visit->fresh();
        });
    }

    /**
     * Create first visit when accepting a ticket
     */
    public function createFirstVisit(
        Ticket $ticket,
        Engineer $engineer,
        VisitSourceEnum $source = VisitSourceEnum::CLIENT_REQUEST
    ): TicketVisit {
        return DB::transaction(function () use ($ticket, $engineer, $source) {
            // Ensure no open visit exists
            $this->assertNoOpenVisit($ticket);

            // Create the first visit
            $visit = TicketVisit::create([
                'ticket_id' => $ticket->id,
                'visit_no' => 1,
                'engineer_id' => $engineer->id,
                'source' => $source,
                'started_at' => now(),
                'ended_at' => null,
                'is_final' => false,
            ]);

            return $visit;
        });
    }

    /**
     * Mark a visit as requiring revisit
     */
    public function markRevisitRequired(
        TicketVisit $visit,
        string $reason
    ): TicketVisit {
        return DB::transaction(function () use ($visit, $reason) {
            // Update or create report form with revisit flag
            $reportForm = $visit->reportForm()->firstOrNew(['ticket_visit_id' => $visit->id]);
            $reportForm->revisit_required = true;
            $reportForm->revisit_reason = $reason;
            $reportForm->save();

            return $visit->fresh();
        });
    }

    /**
     * Get the next visit number for a ticket
     */
    private function getNextVisitNumber(Ticket $ticket): int
    {
        $maxVisitNo = $ticket->visits()->max('visit_no') ?? 0;
        return $maxVisitNo + 1;
    }
}

