<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EngineerTicketsController extends Controller
{
    use ApiResponse;

    /**
     * Display a listing of tickets assigned to the authenticated engineer.
     * If engineer has selected a branch, filter by that branch.
     */
    public function index(Request $request): JsonResponse|AnonymousResourceCollection
    {
        $user = $request->user();
        $engineer = $user->employable;
        
        $filters = $request->only([
            'status',
            'type',
            'priority',
            'date_from',
            'date_to',
            'per_page'
        ]);

        // Build query for engineer's assigned tickets
        $query = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedBranch',
            'clientRequestDetails'
        ])
        ->where('assigned_engineer_id', $engineer->id);

        // Filter by current selected branch if set
        if ($engineer->current_branch_id) {
            $query->where('assigned_branch_id', $engineer->current_branch_id);
        }

        // Apply standard filters
        $tickets = $query->filter($filters)->paginate($filters['per_page'] ?? 15);

        return $this->apiResponse(
            'success',
            'Tickets retrieved successfully',
            null,
            TicketResource::collection($tickets)
        );
    }

    /**
     * Display the specified ticket.
     * Engineer must be assigned to the ticket.
     */
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        // Verify engineer is assigned to this ticket
        abort_unless(
            $ticket->assigned_engineer_id === $engineer->id,
            403,
            'You are not assigned to this ticket'
        );

        // Load relationships
        $ticket->load([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'assignedBranch',
            'clientRequestDetails',
            'visits.reportForm',
            'visits.signatures',
            'transfers.fromBranch',
            'transfers.toBranch',
            'transfers.transferredBy'
        ]);

        return $this->apiResponse(
            'success',
            'Ticket retrieved successfully',
            null,
            new TicketResource($ticket)
        );
    }
}

