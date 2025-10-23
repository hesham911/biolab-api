<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketConversation;
use App\Models\TicketMessage;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TicketConversationsController extends Controller
{
    use ApiResponse;

    /**
     * List conversations for a ticket.
     */
    public function index(Request $request, Ticket $ticket): JsonResponse
    {
        $conversations = $ticket->conversations()
            ->with(['openedBy', 'messages.attachments'])
            ->orderBy('created_at', 'desc')
            ->paginate($request->query('per_page', 15));

        return $this->apiResponse(
            'success',
            'Conversations retrieved successfully',
            null,
            $conversations
        );
    }

    /**
     * Create a new conversation.
     */
    public function store(Request $request, Ticket $ticket): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000',
            'message' => 'required|string|max:1000',
            'attachments.*' => 'sometimes|file|mimes:jpeg,png,jpg,gif,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse('Validation failed', $validator->errors());
        }

        $user = $request->user();

        return DB::transaction(function () use ($ticket, $request, $user) {
            // Create conversation
            $conversation = TicketConversation::create([
                'ticket_id' => $ticket->id,
                'opened_by_type' => get_class($user->employable),
                'opened_by_id' => $user->employable->id,
                'reason' => $request->input('reason'),
                'created_at' => now(),
            ]);

            // Create initial message
            $message = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'ticket_conversation_id' => $conversation->id,
                'sender_type' => get_class($user->employable),
                'sender_id' => $user->employable->id,
                'message' => $request->input('message'),
                'created_at' => now(),
            ]);

            // Handle attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $message->addMedia($file)
                        ->toMediaCollection('attachments');
                }
            }

            return $this->apiResponse(
                'success',
                'Conversation created successfully',
                null,
                $conversation->load(['openedBy', 'messages.attachments']),
                201
            );
        });
    }

    /**
     * Add a message to a conversation.
     */
    public function addMessage(Request $request, Ticket $ticket, TicketConversation $conversation): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'message' => 'required|string|max:1000',
            'attachments.*' => 'sometimes|file|mimes:jpeg,png,jpg,gif,pdf|max:5120',
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse('Validation failed', $validator->errors());
        }

        if (!$conversation->isOpen()) {
            return $this->apiResponse(
                'error',
                'Cannot add message to closed conversation',
                null,
                null,
                409
            );
        }

        $user = $request->user();

        return DB::transaction(function () use ($ticket, $conversation, $request, $user) {
            // Create message
            $message = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'ticket_conversation_id' => $conversation->id,
                'sender_type' => get_class($user->employable),
                'sender_id' => $user->employable->id,
                'message' => $request->input('message'),
                'created_at' => now(),
            ]);

            // Handle attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $message->addMedia($file)
                        ->toMediaCollection('attachments');
                }
            }

            return $this->apiResponse(
                'success',
                'Message added successfully',
                null,
                $message->load('attachments'),
                201
            );
        });
    }

    /**
     * Close a conversation.
     */
    public function close(Request $request, Ticket $ticket, TicketConversation $conversation): JsonResponse
    {
        if (!$conversation->isOpen()) {
            return $this->apiResponse(
                'error',
                'Conversation is already closed',
                null,
                null,
                409
            );
        }

        $conversation->close();

        return $this->apiResponse(
            'success',
            'Conversation closed successfully',
            null,
            $conversation->fresh()
        );
    }
}
