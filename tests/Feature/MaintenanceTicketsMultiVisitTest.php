<?php

namespace Tests\Feature;

use App\Enum\TicketStatusEnum;
use App\Enum\VisitSourceEnum;
use App\Models\Engineer;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketStateService;
use App\Services\V1\VisitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceTicketsMultiVisitTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that only one open visit is allowed per ticket
     */
    public function test_only_one_open_visit_allowed()
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatusEnum::ACCEPTED]);
        $engineer = Engineer::factory()->create();
        
        // Create first open visit
        TicketVisit::create([
            'ticket_id' => $ticket->id,
            'visit_no' => 1,
            'engineer_id' => $engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
            'ended_at' => null,
        ]);

        $visitService = app(VisitService::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already has an open visit');
        
        $visitService->createRevisit($ticket, $engineer);
    }

    /**
     * Test ticket state transitions
     */
    public function test_ticket_state_transitions()
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatusEnum::ASSIGNED]);
        $stateService = app(TicketStateService::class);

        // Can transition from assigned to accepted
        $ticket = $stateService->transition($ticket, TicketStatusEnum::ACCEPTED);
        $this->assertEquals(TicketStatusEnum::ACCEPTED, $ticket->status);
        $this->assertNotNull($ticket->accepted_at);

        // Cannot go back to assigned (invalid transition)
        $this->expectException(\InvalidArgumentException::class);
        $stateService->transition($ticket, TicketStatusEnum::ASSIGNED);
    }

    /**
     * Test status log creation
     */
    public function test_status_log_created_on_transition()
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatusEnum::ASSIGNED]);
        $stateService = app(TicketStateService::class);

        $ticket = $stateService->transition($ticket, TicketStatusEnum::ACCEPTED);

        $this->assertDatabaseHas('ticket_status_logs', [
            'ticket_id' => $ticket->id,
            'old_status' => TicketStatusEnum::ASSIGNED->value,
            'new_status' => TicketStatusEnum::ACCEPTED->value,
        ]);
    }

    /**
     * Test revisit creation
     */
    public function test_revisit_creation()
    {
        $ticket = Ticket::factory()->create(['status' => TicketStatusEnum::REVISIT_REQUIRED]);
        $engineer = Engineer::factory()->create();
        $visitService = app(VisitService::class);

        $visit = $visitService->createRevisit($ticket, $engineer);

        $this->assertEquals(VisitSourceEnum::REVISIT, $visit->source);
        $this->assertEquals($ticket->id, $visit->ticket_id);
        $this->assertEquals($engineer->id, $visit->engineer_id);
        $this->assertNotNull($visit->started_at);
        $this->assertNull($visit->ended_at);
    }

    /**
     * Test visit numbering increments correctly
     */
    public function test_visit_number_increments()
    {
        $ticket = Ticket::factory()->create();
        $engineer = Engineer::factory()->create();

        // Create first visit
        TicketVisit::create([
            'ticket_id' => $ticket->id,
            'visit_no' => 1,
            'engineer_id' => $engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
            'ended_at' => now(),
        ]);

        $visitService = app(VisitService::class);
        $revisit = $visitService->createRevisit($ticket, $engineer);

        $this->assertEquals(2, $revisit->visit_no);
    }
}

