<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Customers\Tickets;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Events\Api\TicketRequested;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Customers\Tickets\CreateClientTicketRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Services\V1\Media\TicketAttachmentNaming;
use App\Services\V1\TicketAssignmentService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private TicketAssignmentService $assignmentService
    ) {
        // Middleware is applied in routes
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $filters = $request->only(['status', 'type', 'priority', 'branch_id', 'engineer_id', 'date_from', 'date_to', 'per_page']);
        $customer = $user->employable;

        if (! $customer) {
            return $this->apiResponse(
                statusMessage: 'failed',
                message: 'Customer No Found',
                errors: null,
                data: TicketResource::collection(collect()),
                status: 404
            );

        }
        $tickets = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'assignedBranch',
            'clientRequestDetails',
            'visits',
            'visits.media',
            'media',
        ])->where('customer_id', $customer->id)->filter($filters)->paginate($filters['per_page'] ?? 15);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Get Tickets successfully',
            errors: null,
            data: TicketResource::collection($tickets),
            status: 200
        );
    }

    public function store(CreateClientTicketRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $customer = $user->employable;

        // Resolve assigned branch directly from customer's linked Biolab branch
        $serial = ProductSerial::with('branch')->findOrFail($data['product_serial_id']);
        $assignedBranchId = $serial->branch?->biolab_branch_id;

        // Create ticket
        $ticket = Ticket::create([
            'customer_id' => $customer->id,
            'product_serial_id' => $data['product_serial_id'],
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::REQUESTED,
            'priority' => $data['priority'] ?? 'normal',
            'requested_at' => now(),
            'assigned_branch_id' => $assignedBranchId,
        ]);

        // Create client request details
        $ticket->clientRequestDetails()->create([
            'alarm_code' => $data['alarm_code'],
            'alarm_message' => $data['alarm_message'],
            'order_type' => $data['order_type'] ?? 'normal',
        ]);

        // Handle attachments. PDF attachments share the flat reports/ directory
        // with report PDFs, where Spatie removes files by basename, so each
        // upload is stored under a unique file name while keeping the client's
        // original name for display.
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $ticket->addMedia($file)
                    ->usingName(TicketAttachmentNaming::displayName($file))
                    ->usingFileName(TicketAttachmentNaming::uniqueFileName($file))
                    ->toMediaCollection('attachments');
            }
        }

        $ticket->load([
            'customer.employee',
            'productSerial.product',
            'clientRequestDetails',
        ]);

        // Fire ticket requested event for dashboard notifications (with logging)
        try {
            event(new TicketRequested($ticket, $customer));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to fire TicketRequested event', [
                'ticket_id' => $ticket->id ?? null,
                'customer_id' => $customer->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Ticket created successfully',
            errors: null,
            data: new TicketResource($ticket),
            status: 201
        );
    }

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
            'visits.media',
            'transfers.fromBranch',
            'transfers.toBranch',
            'transfers.transferredBy',
            'media',
        ]);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Ticket retrieved successfully',
            errors: null,
            data: new TicketResource($ticket)
        );
    }

    public function getProducts(Request $request): JsonResponse
    {
        $user = $request->user();

        $customer = $user->employable;

        $products = Product::query()->whereHas('serials', function ($q) use ($customer) {
            $q->where('organization_id', $customer->organization_id)->where('is_blocked', 0);
        })->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'products retrieved successfully',
            errors: null,
            data: $products
        );
    }

    public function getSerials(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        $customer = $user->employable;
        $serials = $product->serials()
            ->where('organization_id', $customer->organization_id)
            ->where('is_blocked', false)
            ->where('is_blocked', false)
            ->get(['id', 'serial_number', 'status', 'product_id', 'serial_number']);

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'products retrieved successfully',
            errors: null,
            data: $serials
        );
    }
}
