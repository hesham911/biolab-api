<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Enum\TicketStatusEnum;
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
            'per_page',
            'search',
            'sort_by',
            'received_by_option_id',
        ]);

        // Convert received_by_option_id to integers if it's an array
        if (isset($filters['received_by_option_id'])) {
            if (is_array($filters['received_by_option_id'])) {
                $filters['received_by_option_id'] = array_map('intval', $filters['received_by_option_id']);
            } else {
                $filters['received_by_option_id'] = (int) $filters['received_by_option_id'];
            }
        }

        // Build query for engineer's assigned tickets
        $query = Ticket::select('tickets.*')
            ->with([
                'customer.employee',
                'productSerial.product',
                'assignedEngineer.employee',
                'assignedBranch',
                'clientRequestDetails',
                'visits',
                'visits.media',
                'media',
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
    /**
     * Get equipment history for a ticket.
     */
    public function equipmentHistory(Request $request, Ticket $ticket): JsonResponse
    {
        //        $user = $request->user();
        //        $engineer = $user->employable;

        // Get filters
        $filters = $request->only([
            'date_from',
            'date_to',
            'sort_by',
            'sort_order',
            'per_page',
        ]);

        // Build query for tickets with same serial
        $query = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'assignedBranch',
            'clientRequestDetails',
            'visits.reportForm',
            'visits.signatures',
            'visits.media',
            'transfers.fromBranch',
            'transfers.toBranch',
            'transfers.transferredBy',
            'media',
        ])
            ->where('status', TicketStatusEnum::COMPLETE)
            ->where('product_serial_id', $ticket->product_serial_id)
            ->where('id', '!=', $ticket->id); // Exclude current ticket

        // Apply date filters
        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // Apply sorting
        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortOrder = $filters['sort_order'] ?? 'desc';

        if ($sortBy == 'equipment') {
            $query->join('product_serials', 'tickets.product_serial_id', '=', 'product_serials.id')
                ->join('products', 'product_serials.product_id', '=', 'products.id')
                ->orderBy('products.name_en', $sortOrder)
                ->orderBy('product_serials.serial_number', $sortOrder);
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Get paginated results
        $history = $query->paginate($filters['per_page'] ?? 15);

        return $this->apiResponse(
            'success',
            'Equipment history retrieved successfully',
            null,
            TicketResource::collection($history)
        );
    }

    /**
     * Display the specified ticket.
     */
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        // Verify engineer is assigned to this ticket
        //        abort_unless(
        //            $ticket->assigned_engineer_id === $engineer->id,
        //            403,
        //            'You are not assigned to this ticket'
        //        );

        // Load relationships
        $ticket->load([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'assignedBranch',
            'clientRequestDetails',
            'visits.reportForm',
            'visits.signatures',
            'visits.media',
            'transfers.fromBranch',
            'transfers.toBranch',
            'transfers.transferredBy',
            'media',
        ]);

        return $this->apiResponse(
            'success',
            'Ticket retrieved successfully',
            null,
            new TicketResource($ticket)
        );
    }
}
