<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Tickets;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Customers\Tickets\CreateClientTicketRequest;
use App\Http\Requests\V1\Dashboard\Tickets\AssignTicketRequest;
use App\Http\Requests\V1\Dashboard\Tickets\TransferTicketRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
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
        private TicketAssignmentService $assignmentService
    ) {
        // Middleware is applied in routes
    }

    /**
     * Display a listing of tickets.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $filters = $request->only(['status', 'type', 'priority', 'branch_id', 'engineer_id', 'date_from', 'date_to', 'per_page']);

        // Apply authorization filters based on user role
        if ($user->hasRole('super-admin') || $user->hasRole('super_admin')) {
            // Super admin can see all tickets
            $tickets = Ticket::with([
                'customer.employee.user',
                'productSerial.product',
                'assignedEngineer.employee.user',
                'assignedBranch',
                'clientRequestDetails'
            ])->filter($filters)->paginate($filters['per_page'] ?? 15);
        } elseif ($user->hasRole('branch-admin') || $user->hasRole('branch_admin')) {
            // Branch admin can see tickets for their branches
            $branchIds = $user->branches()->pluck('branch_id');
            $tickets = Ticket::with([
                'customer.employee.user',
                'productSerial.product',
                'assignedEngineer.employee.user',
                'assignedBranch',
                'clientRequestDetails'
            ])->whereIn('assigned_branch_id', $branchIds)->filter($filters)->paginate($filters['per_page'] ?? 15);
        } elseif ($user->hasRole('engineer')) {
            // Engineer can see only assigned tickets
            $engineer = $user->employee?->employable;
            if (!$engineer) {
                return TicketResource::collection(collect());
            }
            $tickets = $this->assignmentService->getTicketsForEngineer($engineer->id, $filters);
        } else {
            // Customer can see only their own tickets
            $customer = $user->employee?->employable;
            if (!$customer) {
                return TicketResource::collection(collect());
            }
            $tickets = Ticket::with([
                'productSerial.product',
                'assignedEngineer.employee.user',
                'assignedBranch',
                'clientRequestDetails'
            ])->where('customer_id', $customer->id)->filter($filters)->paginate($filters['per_page'] ?? 15);
        }

        return TicketResource::collection($tickets);
    }

    /**
     * Store a newly created client ticket.
     */
    public function store(CreateClientTicketRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $customer = $user->employee->employable;

        // Create ticket
        $ticket = Ticket::create([
            'customer_id' => $customer->id,
            'product_serial_id' => $data['product_serial_id'],
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::REQUESTED,
            'priority' => $data['priority'] ?? 'normal',
            'requested_at' => now(),
        ]);

        // Create client request details
        $ticket->clientRequestDetails()->create([
            'alarm_code' => $data['alarm_code'],
            'alarm_message' => $data['alarm_message'],
            'order_type' => $data['order_type'] ?? 'normal',
        ]);

        // Handle attachments
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $ticket->addMediaFromRequest('attachments')
                    ->toMediaCollection('attachments');
            }
        }

        $ticket->load([
            'customer.employee.user',
            'productSerial.product',
            'clientRequestDetails'
        ]);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Ticket created successfully',
            errors: null,
            data: new TicketResource($ticket),
            status: 201
        );
    }

    /**
     * Display the specified ticket.
     */
    public function show(Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        $ticket->load([
            'customer.employee.user',
            'productSerial.product',
            'assignedEngineer.employee.user',
            'assignedBranch',
            'clientRequestDetails',
            'visits.reportForm',
            'visits.signatures',
            'transfers.fromBranch',
            'transfers.toBranch',
            'transfers.transferredBy'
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
        $this->authorize('assign', $ticket);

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
        $engineers = $this->assignmentService->getAvailableEngineersForBranch($branchId);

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
}