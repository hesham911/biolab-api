<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\CreatePeriodicTicketRequest;
use App\Http\Resources\V1\TicketResource;
use App\Services\V1\PeriodicTicketService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
class PeriodicTicketsController extends Controller
{

    public function __construct(
        private PeriodicTicketService $periodicService
    ) {
        $this->middleware('auth:api');
    }

    /**
     * Display a listing of periodic tickets for the authenticated engineer.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $engineer = $user->employee->employable;
        $filters = $request->only(['status', 'customer_id', 'date_from', 'date_to', 'per_page']);

        $tickets = $this->periodicService->getPeriodicTicketsForEngineer($engineer->id, $filters);

        return TicketResource::collection($tickets);
    }

    /**
     * Store a newly created periodic ticket.
     */
    public function store(CreatePeriodicTicketRequest $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employee->employable;
        $data = $request->validated();

        $ticket = $this->periodicService->createPeriodicTicket(
            $engineer->id,
            $data['customer_id'],
            $data['product_serial_id'],
            $data
        );

        return $this->successResponse(
            new TicketResource($ticket),
            'Periodic ticket created successfully',
            201
        );
    }

    /**
     * Get customers available for the authenticated engineer.
     */
    public function customers(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employee->employable;

        $customers = $this->periodicService->getCustomersForEngineer($engineer->id);

        return $this->successResponse($customers);
    }

    /**
     * Get product serials available for the authenticated engineer.
     */
    public function productSerials(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employee->employable;
        $customerId = $request->query('customer_id');

        $productSerials = $this->periodicService->getProductSerialsForEngineer($engineer->id, $customerId);

        return $this->successResponse($productSerials);
    }

    /**
     * Get maintenance schedule for the authenticated engineer.
     */
    public function schedule(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employee->employable;
        
        $from = $request->query('from') ? new \DateTime($request->query('from')) : null;
        $to = $request->query('to') ? new \DateTime($request->query('to')) : null;

        $schedule = $this->periodicService->getMaintenanceSchedule($engineer->id, $from, $to);

        return $this->successResponse($schedule);
    }

    /**
     * Schedule multiple periodic maintenance tasks.
     */
    public function scheduleMultiple(Request $request): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employee->employable;
        
        $request->validate([
            'maintenance_data' => 'required|array|min:1',
            'maintenance_data.*.customer_id' => 'required|exists:customers,id',
            'maintenance_data.*.product_serial_id' => 'required|exists:product_serials,id',
            'maintenance_data.*.priority' => 'sometimes|in:normal,urgent',
            'maintenance_data.*.scheduled_for' => 'sometimes|date',
            'maintenance_data.*.notes' => 'sometimes|string|max:1000',
        ]);

        $scheduledTickets = $this->periodicService->schedulePeriodicMaintenance(
            $engineer->id,
            $request->input('maintenance_data')
        );

        return $this->successResponse(
            TicketResource::collection($scheduledTickets),
            'Periodic maintenance scheduled successfully',
            201
        );
    }
}