<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Dashboard\Tickets\AssignTicketRequest;
use App\Http\Requests\V1\Dashboard\Tickets\TransferTicketRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\Dashboard\BranchScopeService;
use App\Services\V1\Delete\TicketDeletionService;
use App\Services\V1\TicketAssignmentService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TicketsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private readonly TicketAssignmentService $assignmentService,
        private readonly TicketDeletionService $deletionService,
    ) {}

    /**
     * Display a listing of tickets.
     */
    public function index(Request $request): JsonResponse|AnonymousResourceCollection
    {
        if (! $request->user()->hasPermissionTo('ticket-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $user = $request->user();

        $filters = $request->only(['status', 'type', 'priority', 'branch_id', 'engineer_id', 'customer_id', 'product_id', 'date_from', 'date_to', 'search', 'ticket_id', 'per_page']);

        $query = Ticket::with([
            'customer.employee',
            'productSerial.product',
            'assignedEngineer.employee',
            'assignedBranch',
            'clientRequestDetails',
        ]);

        BranchScopeService::applyBranchScope($query, $user, 'assigned_branch_id');

        $tickets = $query->orderByDesc('id')->filter($filters)->paginate($filters['per_page'] ?? 15);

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
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('ticket-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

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
            'media',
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
        if (! $request->user()->hasPermissionTo('ticket-assign')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $request->validated();
        $user = $request->user();

        $assignedTicket = $this->assignmentService->assignTicket(
            $ticket,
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
     * Get customers for filter dropdown.
     */
    public function filterCustomers(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Customer::query()
            ->whereHas('tickets', function ($q) use ($user) {
                BranchScopeService::applyBranchScope($q, $user, 'assigned_branch_id');
            });

        $customers = $query
            ->with('employee:id,name,employable_id,employable_type')
            ->select('id')
            ->distinct()
            ->get()
            ->map(function ($customer) {
                return [
                    'id' => $customer->id,
                    'name' => $customer->employee?->name ?? 'N/A',
                ];
            })
            ->sortBy('name')
            ->values();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Customers retrieved successfully',
            errors: null,
            data: $customers
        );
    }

    /**
     * Get products for filter dropdown.
     */
    public function filterProducts(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Product::query()
            ->whereHas('serials.tickets', function ($q) use ($user) {
                BranchScopeService::applyBranchScope($q, $user, 'assigned_branch_id');
            });

        $products = $query
            ->select('id', 'name_en', 'name_ar')
            ->distinct()
            ->orderBy('name_en')
            ->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Products retrieved successfully',
            errors: null,
            data: $products
        );
    }

    /**
     * Get engineers for filter dropdown.
     */
    public function filterEngineers(Request $request): JsonResponse
    {
        $user = $request->user();

        $engineers = Engineer::query()
            ->whereHas('tickets', function ($q) use ($user) {
                BranchScopeService::applyBranchScope($q, $user, 'assigned_branch_id');
            })
            ->with('employee:id,name,employable_id,employable_type')
            ->select('id')
            ->distinct()
            ->get()
            ->map(fn ($engineer) => [
                'id' => $engineer->id,
                'name' => $engineer->employee?->name ?? 'N/A',
            ])
            ->sortBy('name')
            ->values();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Engineers retrieved successfully',
            errors: null,
            data: $engineers
        );
    }

    /**
     * Get branches for filter dropdown.
     */
    public function filterBranches(Request $request): JsonResponse
    {
        $user = $request->user();

        $branches = Branch::query()
            ->whereHas('tickets', function ($q) use ($user) {
                BranchScopeService::applyBranchScope($q, $user, 'assigned_branch_id');
            })
            ->select('id', 'name_en', 'name_ar')
            ->orderBy('name_en')
            ->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'Branches retrieved successfully',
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

        // Self-healing: regenerate on demand if the stored PDF is stale (an
        // earlier post-commit regeneration may have failed). Idempotent and
        // advisory-lock protected; a failure leaves the previous PDF in place.
        app(\App\Services\V1\TicketReportService::class)->ensureReportPdfCurrent($visit);

        $media = $visit->fresh()->getFirstMedia('report_pdf');

        if (! $media) {
            abort(404, 'Report PDF not found for this visit');
        }

        return response()->download($media->getPath(), $media->file_name);
    }

    public function destroy(Request $request, Ticket $ticket): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('ticket-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $this->authorize('delete', $ticket);

        if (! $this->deletionService->canDelete($ticket)) {
            $errors = $this->deletionService->getDeletionErrors($ticket);

            return $this->apiResponse(
                'error',
                'لا يمكن حذف طلب الصيانة',
                $errors,
                null,
                422
            );
        }

        $ticket->delete();

        return $this->apiResponse(
            'success',
            'تم حذف طلب الصيانة بنجاح',
            null,
            null,
            200
        );
    }
}
