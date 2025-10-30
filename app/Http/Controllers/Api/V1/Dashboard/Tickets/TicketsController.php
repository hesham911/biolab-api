<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Tickets;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Customers\Tickets\CreateClientTicketRequest;
use App\Http\Requests\V1\Dashboard\Tickets\AssignTicketRequest;
use App\Http\Requests\V1\Dashboard\Tickets\TransferTicketRequest;
use App\Http\Resources\V1\Branches\BranchResource;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketAssignmentService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class TicketsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private readonly TicketAssignmentService $assignmentService
    ) {

    }

    /**
     * Display a listing of tickets.
     */
    public function index(Request $request): JsonResponse|AnonymousResourceCollection
    {
        $user = $request->user();

        $filters = $request->only(['status', 'type', 'priority', 'branch_id', 'engineer_id', 'date_from', 'date_to', 'search', 'per_page']);

        // Apply authorization filters based on user role
        if ($user->type == 'super-admin') {

            // Super admin can see all tickets
            $tickets = Ticket::with([
                'customer.employee',
                'productSerial.product',
                'assignedEngineer.employee',
                'assignedBranch',
                'clientRequestDetails',
                //'media'
            ])->orderByDesc('id')->filter($filters)->paginate($filters['per_page'] ?? 15);
        } else {
            $branchIds = $user->branches()->pluck('branch_id');
            $tickets = Ticket::with([
                'customer.employee',
                'productSerial.product',
                'assignedEngineer.employee.',
                'assignedBranch',
                'clientRequestDetails',
                //'media'
            ])->whereIn('assigned_branch_id', $branchIds)->orderByDesc('id')->filter($filters)->paginate($filters['per_page'] ?? 15);
        }
        return $this->apiResponse(
            'success Data return',
            null,
            null,
            TicketResource::collection($tickets),
            200
        );
    }


    /**
     * Display the specified ticket.
     */
    public function show(Ticket $ticket): JsonResponse
    {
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
            'transfers.transferredBy',
            'media'
        ]);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Ticket retrieved successfully',
            errors: null,
            data: new TicketResource($ticket)
        );
    }

    /**
     * Assign a ticket to an engineer.
     */
    public function assign(AssignTicketRequest $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $assignedTicket = $this->assignmentService->assignTicket(
            $ticket,
            $data['branch_id'],
            $data['engineer_id'],
            $user
        );

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Ticket assigned successfully',
            errors: null,
            data: new TicketResource($assignedTicket)
        );
    }

    /**
     * Transfer a ticket to another branch.
     */
    public function transfer(TransferTicketRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('transfer', $ticket);

        $data = $request->validated();
        $user = $request->user();

        $transferredTicket = $this->assignmentService->transferTicket(
            $ticket,
            $data['to_branch_id'],
            $data['reason'],
            $user
        );

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Ticket transferred successfully',
            errors: null,
            data: new TicketResource($transferredTicket)
        );
    }

    /**
     * Get available engineers for a branch.
     */
    public function availableEngineers(Request $request, int $branchId): JsonResponse
    {
        $ticket = null;
        if ($ticketId = $request->query('ticket_id')) {
            $ticket = Ticket::findOrFail($ticketId);
        }

        $engineers = $this->assignmentService->getAvailableEngineersForBranch($branchId, $ticket);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Available engineers retrieved successfully',
            errors: null,
            data: $engineers
        );
    }

    /**
     * Get branches for a customer.
     */
    public function customerBranches(Request $request, int $customerId): JsonResponse
    {
        $branches = $this->assignmentService->getBranchesForCustomer($customerId);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Customer branches retrieved successfully',
            errors: null,
            data: $branches
        );
    }

    /**
     * Download PDF report for a visit.
     */
    public function downloadVisitReport(Request $request, Ticket $ticket, TicketVisit $visit): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $this->authorize('view', $ticket);

        $media = $visit->getFirstMedia('report_pdf');
        
        if (!$media) {
            abort(404, 'Report PDF not found for this visit');
        }

        return response()->download($media->getPath(), $media->file_name);
    }
}