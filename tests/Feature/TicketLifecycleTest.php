<?php

namespace Tests\Feature;

use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;
    private Engineer $engineer;
    private Branch $branch;
    private ProductSerial $productSerial;

    protected function setUp(): void
    {
        parent::setUp();

        // Create test data
        $this->customer = Customer::factory()->create();
        $this->engineer = Engineer::factory()->create();
        $this->branch = Branch::factory()->create();
        $this->productSerial = ProductSerial::factory()->create();

        // Link engineer to branch
        $this->engineer->branches()->attach($this->branch->id, [
            'is_available' => true,
        ]);
        $this->engineer->update(['current_branch_id' => $this->branch->id]);
    }

    public function test_client_request_lifecycle(): void
    {
        Storage::fake('public');

        // Create client request ticket
        $ticket = Ticket::factory()->create([
            'customer_id' => $this->customer->id,
            'product_serial_id' => $this->productSerial->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::REQUESTED,
            'assigned_branch_id' => $this->branch->id,
        ]);

        $ticket->clientRequestDetails()->create([
            'alarm_code' => 'E123',
            'alarm_message' => 'Test alarm',
            'order_type' => 'normal',
        ]);

        // Add customer images
        $image = UploadedFile::fake()->image('test.jpg');
        $ticket->addMedia($image)->toMediaCollection('attachments');

        // Assign to engineer
        $ticket = $ticket->fresh();
        $ticket->update([
            'status' => TicketStatusEnum::ASSIGN,
            'assigned_engineer_id' => $this->engineer->id,
            'assigned_at' => now(),
        ]);

        $this->assertEquals(TicketStatusEnum::ASSIGN, $ticket->status);
        $this->assertEquals($this->engineer->id, $ticket->assigned_engineer_id);

        // Engineer accepts
        $ticket = $ticket->fresh();
        $ticket->update([
            'status' => TicketStatusEnum::ACCEPT,
            'accepted_at' => now(),
        ]);

        $this->assertEquals(TicketStatusEnum::ACCEPT, $ticket->status);

        // Create visit
        $visit = $ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'started_at' => now(),
            'ended_at' => now(),
            'is_final' => true,
        ]);

        // Submit report form
        $reportForm = $visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => \App\Enum\InstrumentWorkingStatusEnum::WORKING,
            'description' => 'Test description',
            'action' => 'Test action',
            'received_by' => [],
        ]);

        // Generate PDF and set need_signature
        $ticket->update([
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'report_submitted_at' => now(),
        ]);

        $this->assertEquals(TicketStatusEnum::NEED_SIGNATURE, $ticket->status);

        // Add signature from engineer app
        $signature = $visit->signatures()->create([
            'signed_by_role' => SignatureRoleEnum::CUSTOMER,
            'name' => 'Test Customer',
            'source' => 'engineer_app',
            'rating' => 5,
            'rating_note' => 'Great service',
            'signed_at' => now(),
        ]);

        $signature->addMedia($image)->toMediaCollection('signature');

        // Complete ticket
        $ticket->update([
            'status' => TicketStatusEnum::COMPLETE,
            'completed_at' => now(),
        ]);

        $this->assertEquals(TicketStatusEnum::COMPLETE, $ticket->status);
    }

    public function test_incomplete_guard(): void
    {
        // Create first incomplete ticket
        $ticket1 = Ticket::factory()->create([
            'customer_id' => $this->customer->id,
            'product_serial_id' => $this->productSerial->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::INCOMPLETE,
            'assigned_branch_id' => $this->branch->id,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        // Try to create another incomplete ticket for same serial
        $this->expectException(\Illuminate\Database\QueryException::class);
        $ticket2 = Ticket::factory()->create([
            'customer_id' => $this->customer->id,
            'product_serial_id' => $this->productSerial->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::INCOMPLETE,
            'assigned_branch_id' => $this->branch->id,
            'assigned_engineer_id' => $this->engineer->id,
        ]);
    }

    public function test_reject_transfer_tracking(): void
    {
        // Create ticket
        $ticket = Ticket::factory()->create([
            'customer_id' => $this->customer->id,
            'product_serial_id' => $this->productSerial->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::ASSIGN,
            'assigned_branch_id' => $this->branch->id,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        // Engineer rejects
        $ticket->actions()->create([
            'type' => 'reject',
            'reason' => 'Test reject reason',
            'created_by' => $this->engineer->id,
            'created_at' => now(),
        ]);

        $ticket->update([
            'status' => TicketStatusEnum::REJECT,
            'rejected_at' => now(),
        ]);

        // Verify action recorded
        $this->assertCount(1, $ticket->actions);
        $action = $ticket->actions->first();
        $this->assertEquals('reject', $action->type);
        $this->assertEquals('Test reject reason', $action->reason);
        $this->assertEquals($this->engineer->id, $action->created_by);

        // Engineer transfers
        $ticket->actions()->create([
            'type' => 'transfer',
            'reason' => 'Test transfer reason',
            'created_by' => $this->engineer->id,
            'created_at' => now(),
        ]);

        $ticket->update([
            'status' => TicketStatusEnum::TRANSFER,
            'transferred_at' => now(),
            'assigned_engineer_id' => null,
        ]);

        // Verify action recorded
        $this->assertCount(2, $ticket->actions);
        $action = $ticket->actions->last();
        $this->assertEquals('transfer', $action->type);
        $this->assertEquals('Test transfer reason', $action->reason);
        $this->assertEquals($this->engineer->id, $action->created_by);
    }
}
