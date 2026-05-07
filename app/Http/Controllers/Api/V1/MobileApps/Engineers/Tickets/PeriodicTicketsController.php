<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Enum\TicketTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\CreatePeriodicTicketRequest;
use App\Http\Resources\V1\Customers\CustomerResource;
use App\Http\Resources\V1\EngineerVisitReportResource;
use App\Http\Resources\V1\TicketResource;
use App\Models\Customer;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\PeriodicTicketService;
use GPBMetadata\Google\Api\Auth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PeriodicTicketsController extends Controller
{
    public function __construct(
        private PeriodicTicketService $periodicService
    ) {
        // $this->middleware('auth:api');
    }

    /**
     * Display a listing of periodic tickets for the authenticated engineer.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;
        $filters = $request->only(['status', 'customer_id', 'date_from', 'date_to', 'per_page']);

        $tickets = $this->periodicService->getPeriodicTicketsForEngineer($engineer->id, $filters);

        return $this->apiResponse(
            'success response',
            'success retrieve Periodic Tickets For Engineer',
            null,
            TicketResource::collection($tickets),
            200
        );
    }

    /**
     * Store a newly created periodic ticket.
     */
    public function store(CreatePeriodicTicketRequest $request): JsonResponse
    {

        $user = $request->user();
        $engineer = $user->employable;
        $data = $request->validated();

        $ticket = $this->periodicService->createPeriodicTicket(
            $engineer->id,
            $data['customer_id'],
            $data['product_serial_id'],
            $data
        );

        return $this->apiResponse(
            'success response',
            'success create Periodic Ticket',
            null,
            new TicketResource($ticket),
            200
        );
    }

    /**
     * Get customers available for the authenticated engineer.
     */
    public function customers(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $customers = $this->periodicService->getCustomersForEngineer($engineer->id);

        return $this->apiResponse(
            'success response',
            'success retrieve Customers For Engineer',
            null,
            $customers,
            200
        );
    }

    /**
     * Get product serials available for the authenticated engineer.
     */
    public function productSerials(Request $request): JsonResponse
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
        ]);

        $customer = Customer::query()->findOrFail($request->customer_id);
        $engineer = \auth()->user()->employable;

        $branches = $customer->branches()->where('biolab_branch_id', $engineer->current_branch_id)->pluck('branches.id');

        $productSerials = ProductSerial::query()
            ->whereIn('branch_id', $branches)
            ->where('organization_id', $customer->organization_id)
            ->select(['id', 'product_id', 'serial_number', 'status'])
            ->with(['product:name_ar,name_en,id'])
            ->get();

        return $this->apiResponse(
            'success response',
            'success retrieve productSerials',
            null,
            $productSerials,
            200
        );
    }

    /**
     * Get maintenance schedule for the authenticated engineer.
     */
    public function schedule(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $from = $request->query('from') ? new \DateTime($request->query('from')) : null;
        $to = $request->query('to') ? new \DateTime($request->query('to')) : null;

        $schedule = $this->periodicService->getMaintenanceSchedule($engineer->id, $from, $to);

        return $this->apiResponse(
            'success response',
            'success to schedule',
            null,
            $schedule,
            200
        );
    }

    /**
     * Schedule multiple periodic maintenance tasks.
     */
    public function scheduleMultiple(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $request->validate([
            'maintenance_data' => 'required|array|min:1',
            'maintenance_data.*.customer_id' => 'required|exists:customers,id',
            'maintenance_data.*.product_serial_id' => 'required|exists:product_serials,id',
            'maintenance_data.*.priority' => 'sometimes|in:normal,urgent',
            'maintenance_data.*.scheduled_for' => 'sometimes|date',
            'maintenance_data.*.notes' => 'sometimes|string',
        ]);

        $scheduledTickets = $this->periodicService->schedulePeriodicMaintenance(
            $engineer->id,
            $request->input('maintenance_data')
        );

        return $this->apiResponse(
            'success response',
            'Periodic maintenance scheduled successfully',
            null,
            TicketResource::collection($scheduledTickets),
            201
        );
    }

    public function customersHavePeriodicTickets(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $perPage = (int) ($request->input('per_page', 15));

        $customers = Customer::query()
            ->with([
                'employee',
                'phones',
                'organization',
                'branches',
                'productSerials.product',
            ])
            ->whereHas('tickets.visits', function ($q) use ($engineer) {
                $q->where('engineer_id', $engineer->id)
                    ->where('source', TicketTypeEnum::PERIODIC);
            })
            ->join('organizations', 'customers.organization_id', '=', 'organizations.id')
            ->orderBy('organizations.name_ar')
            ->select('customers.*')
            ->paginate($perPage);

        return $this->apiResponse(
            'success',
            'Customers retrieved successfully',
            null,
            CustomerResource::collection($customers)
        );
    }

    public function customerPeriodicTickets(Request $request, Customer $customer): JsonResponse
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
        ]);
        $query = Ticket::with([
            'productSerial.product',
            'visits.reportForm',
            'visits.signatures',
        ])
            ->where('customer_id', $customer->id)
            ->where('type', TicketTypeEnum::PERIODIC)
            ->whereHas('visits', function ($q) use ($engineer) {
                $q->where('engineer_id', $engineer->id);
            });
        if ($engineer->current_branch_id) {
            $query->where('assigned_branch_id', $engineer->current_branch_id);
        }

        $tickets = $query->filter($filters)->paginate($filters['per_page'] ?? 15);

        return $this->apiResponse(
            'success',
            'Tickets retrieved successfully',
            null,
            TicketResource::collection($tickets)
        );
    }

    public function customerPeriodicTicketVisits(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $perPage = (int) ($request->input('per_page', 15));

        $visits = TicketVisit::with([
            'ticket.customer.employee',
            'ticket.productSerial.product',
            'ticket.assignedBranch',
            'signatures',
            'reportForm',
            'media',
        ])
            ->where('engineer_id', $engineer->id)
            ->where('ticket_id', $ticket->id)
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return $this->apiResponse(
            'success',
            'Customer visits retrieved successfully',
            null,
            EngineerVisitReportResource::collection($visits)
        );
    }
}
