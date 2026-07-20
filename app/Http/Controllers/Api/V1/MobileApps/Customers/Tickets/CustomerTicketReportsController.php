<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Customers\Tickets;

use App\Enum\SignatureRoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Customers\Tickets\AddCustomerSignatureRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketReportService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerTicketReportsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private TicketReportService $reportService
    ) {
        //
    }

    /**
     * Customer adds their signature (instrument_user) to a visit.
     */
    public function addSignature(AddCustomerSignatureRequest $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        // Record-level authorization: the customer may only sign a ticket that
        // belongs to their own customer account.
        if (! Gate::forUser($request->user())->allows('submitSignatureAsCustomer', $ticket)) {
            return $this->apiResponse(
                'error',
                __('tickets.authorization.customer_not_owner'),
                [__('tickets.authorization.customer_not_owner')],
                null,
                403
            );
        }

        // The route visit must belong to the route ticket.
        if ($visit->ticket_id !== $ticket->id) {
            return $this->apiResponse(
                'error',
                __('tickets.validation.visit_ticket_mismatch'),
                [__('tickets.validation.visit_ticket_mismatch')],
                null,
                422
            );
        }

        $data = $request->validated();

        try {
            $signature = $this->reportService->addSignature(
                $visit,
                SignatureRoleEnum::CUSTOMER,
                $data['name'],
                $request->file('signature'),
                'client_app',
                $data['rating'] ?? null,
                $data['rating_note'] ?? null
            );

            return $this->apiResponse(
                'success',
                $this->reportService->pdfRegenerationWarning() ?? 'Signature added successfully',
                null,
                [
                    'signature' => $signature,
                    'ticket' => new TicketResource($ticket->fresh()),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return $this->apiResponse('error', $e->getMessage(), null, null, 409);
        }
    }

    /**
     * Get report form data for a visit (for customer view).
     */
    public function getReportForm(Request $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        $reportData = $this->reportService->getReportFormData($visit);

        return $this->apiResponse(
            'success',
            null,
            null,
            $reportData
        );
    }

    /**
     * Download PDF report for a visit (for customer).
     */
    public function downloadReport(Request $request, Ticket $ticket, TicketVisit $visit): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        // Self-healing: regenerate on demand if the stored PDF is stale (an
        // earlier post-commit regeneration may have failed). Idempotent and
        // advisory-lock protected; a failure leaves the previous PDF in place.
        $this->reportService->ensureReportPdfCurrent($visit);

        $media = $visit->fresh()->getFirstMedia('report_pdf');

        if (! $media) {
            abort(404, 'Report not found');
        }

        return response()->download($media->getPath(), $media->name);
    }
}
