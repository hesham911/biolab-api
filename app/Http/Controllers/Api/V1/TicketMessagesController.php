<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TicketMessageResource;
use App\Models\Ticket;
use App\Services\V1\TicketMessagingService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TicketMessagesController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private TicketMessagingService $messagingService
    ) {
    }

    /**
     * List messages for a ticket
     */
    public function index(Request $request, Ticket $ticket): JsonResponse
    {
        // Check authorization
        $this->authorize('view', $ticket);

        // Paginate messages
        $messages = $ticket->messages()
            ->with('sender', 'conversation')
            ->orderBy('created_at', 'asc')
            ->paginate(50);

        return $this->apiResponse(
            'success',
            null,
            null,
            TicketMessageResource::collection($messages)->response()->getData()
        );
    }

    /**
     * Create a new message for a ticket
     */
    public function store(Request $request, Ticket $ticket): JsonResponse
    {
        // Check authorization
        $this->authorize('view', $ticket);

        // Validate request
        $validator = Validator::make($request->all(), [
            'message' => 'required|string|max:5000',
            'attachments' => 'sometimes|array|max:5',
            'attachments.*' => 'file|mimes:jpeg,png,jpg,gif,pdf|max:10240', // 10MB max
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse('Validation failed', $validator->errors());
        }

        // Get attachments if any
        $attachments = [];
        if ($request->hasFile('attachments')) {
            $attachments = $request->file('attachments');
        }

        // Create message
        $message = $this->messagingService->createMessage(
            $ticket,
            $request->user(),
            $request->input('message'),
            $attachments
        );

        return $this->apiResponse(
            'success',
            'Message sent successfully',
            null,
            new TicketMessageResource($message),
            201
        );
    }
}

