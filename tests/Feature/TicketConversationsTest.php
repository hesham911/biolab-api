<?php

namespace Tests\Feature;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Models\TicketConversation;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketConversationsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;
    private Engineer $engineer;
    private Branch $branch;
    private ProductSerial $productSerial;
    private Ticket $ticket;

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

        // Create ticket
        $this->ticket = Ticket::factory()->create([
            'customer_id' => $this->customer->id,
            'product_serial_id' => $this->productSerial->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::ACCEPT,
            'assigned_branch_id' => $this->branch->id,
            'assigned_engineer_id' => $this->engineer->id,
        ]);
    }

    public function test_open_conversation(): void
    {
        Storage::fake('public');

        // Create conversation
        $conversation = TicketConversation::create([
            'ticket_id' => $this->ticket->id,
            'opened_by_type' => get_class($this->engineer),
            'opened_by_id' => $this->engineer->id,
            'reason' => 'Test conversation reason',
            'created_at' => now(),
        ]);

        // Add initial message
        $message = TicketMessage::create([
            'ticket_id' => $this->ticket->id,
            'ticket_conversation_id' => $conversation->id,
            'sender_type' => get_class($this->engineer),
            'sender_id' => $this->engineer->id,
            'message' => 'Test message',
            'created_at' => now(),
        ]);

        // Add image attachment
        $image = UploadedFile::fake()->image('test.jpg');
        $message->addMedia($image)->toMediaCollection('attachments');

        // Verify conversation
        $this->assertDatabaseHas('ticket_conversations', [
            'id' => $conversation->id,
            'ticket_id' => $this->ticket->id,
            'opened_by_type' => get_class($this->engineer),
            'opened_by_id' => $this->engineer->id,
            'reason' => 'Test conversation reason',
            'closed_at' => null,
        ]);

        // Verify message
        $this->assertDatabaseHas('ticket_messages', [
            'id' => $message->id,
            'ticket_id' => $this->ticket->id,
            'ticket_conversation_id' => $conversation->id,
            'sender_type' => get_class($this->engineer),
            'sender_id' => $this->engineer->id,
            'message' => 'Test message',
        ]);

        // Verify attachment
        $this->assertCount(1, $message->getMedia('attachments'));
        $this->assertEquals('test.jpg', $message->getFirstMedia('attachments')->name);
    }

    public function test_add_message_to_conversation(): void
    {
        // Create conversation
        $conversation = TicketConversation::create([
            'ticket_id' => $this->ticket->id,
            'opened_by_type' => get_class($this->engineer),
            'opened_by_id' => $this->engineer->id,
            'reason' => 'Test conversation reason',
            'created_at' => now(),
        ]);

        // Add message from customer
        $message = TicketMessage::create([
            'ticket_id' => $this->ticket->id,
            'ticket_conversation_id' => $conversation->id,
            'sender_type' => get_class($this->customer),
            'sender_id' => $this->customer->id,
            'message' => 'Test reply',
            'created_at' => now(),
        ]);

        // Verify message
        $this->assertDatabaseHas('ticket_messages', [
            'id' => $message->id,
            'ticket_id' => $this->ticket->id,
            'ticket_conversation_id' => $conversation->id,
            'sender_type' => get_class($this->customer),
            'sender_id' => $this->customer->id,
            'message' => 'Test reply',
        ]);
    }

    public function test_close_conversation(): void
    {
        // Create conversation
        $conversation = TicketConversation::create([
            'ticket_id' => $this->ticket->id,
            'opened_by_type' => get_class($this->engineer),
            'opened_by_id' => $this->engineer->id,
            'reason' => 'Test conversation reason',
            'created_at' => now(),
        ]);

        // Close conversation
        $conversation->close();

        // Verify closed
        $this->assertNotNull($conversation->closed_at);
        $this->assertFalse($conversation->isOpen());
    }

    public function test_cannot_add_message_to_closed_conversation(): void
    {
        // Create conversation
        $conversation = TicketConversation::create([
            'ticket_id' => $this->ticket->id,
            'opened_by_type' => get_class($this->engineer),
            'opened_by_id' => $this->engineer->id,
            'reason' => 'Test conversation reason',
            'created_at' => now(),
            'closed_at' => now(),
        ]);

        // Try to add message
        $this->expectException(\InvalidArgumentException::class);
        TicketMessage::create([
            'ticket_id' => $this->ticket->id,
            'ticket_conversation_id' => $conversation->id,
            'sender_type' => get_class($this->customer),
            'sender_id' => $this->customer->id,
            'message' => 'Test reply',
            'created_at' => now(),
        ]);
    }
}
