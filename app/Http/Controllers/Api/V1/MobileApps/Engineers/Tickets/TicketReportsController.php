<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Enum\SignatureRoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\AcceptTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\RejectTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\StartVisitRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\SubmitReportFormRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\AddSignatureRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketReportService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class TicketReportsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private TicketReportService $reportService
    ) {
        //
    }

    /**
     * Accept a ticket.
     */
    public function accept(AcceptTicketRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('accept', $ticket);

        $user = $request->user();
        $engineer = $user->employee->employable;

        $acceptedTicket = $this->reportService->acceptTicket($ticket, $engineer->id);

        return $this->apiResponse(
            'success',
            'Ticket accepted successfully',
            null,
            new TicketResource($acceptedTicket)
        );
    }

    /**
     * Reject a ticket.
     */
    public function reject(RejectTicketRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('reject', $ticket);

        $user = $request->user();
        $engineer = $user->employee->employable;
        $data = $request->validated();

        $rejectedTicket = $this->reportService->rejectTicket(
            $ticket,
            $engineer->id,
            $data['reason']
        );

        return $this->apiResponse(
            'success',
            'Ticket rejected successfully',
            null,
            new TicketResource($rejectedTicket)
        );
    }

    /**
     * Start a visit for a ticket.
     */
    public function startVisit(StartVisitRequest $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('startVisit', $ticket);

        $user = $request->user();
        $engineer = $user->employee->employable;

        $visit = $this->reportService->startVisit($ticket, $engineer->id);

        return $this->apiResponse(
            'success',
            'Visit started successfully',
            null,
            [
                'visit_id' => $visit->id,
                'ticket' => new TicketResource($ticket->fresh()),
            ]
        );
    }

    /**
     * Submit report form for a visit.
     */
    public function submitReportForm(SubmitReportFormRequest $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        $this->authorize('submitReport', $visit);

        $data = $request->validated();
        $reportForm = $this->reportService->submitReportForm($visit, $data);

        return $this->apiResponse(
            'success',
            'Report form submitted successfully',
            null,
            [
                'report_form' => $reportForm,
                'is_complete' => $reportForm->isComplete(),
            ]
        );
    }

    /**
     * Add signature to a visit.
     */
    public function addSignature(AddSignatureRequest $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        $this->authorize('addSignature', $visit);

        $data = $request->validated();
        $signature = $this->reportService->addSignature(
            $visit,
            SignatureRoleEnum::from($data['role']),
            $data['name'],
            $request->file('signature')
        );

        return $this->apiResponse(
            'success',
            'Signature added successfully',
            null,
            [
                'signature' => $signature,
                'has_all_signatures' => $visit->fresh()->hasAllSignatures(),
            ]
        );
    }

    /**
     * Finish a visit.
     */
    public function finishVisit(Request $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        //$this->authorize('finishVisit', $visit);

        $completedTicket = $this->reportService->finishVisit($visit);

        return $this->apiResponse(
            'success',
            'Visit completed successfully',
            null,
            new TicketResource($completedTicket)
        );
    }

    /**
     * Get report form data for a visit.
     */
    public function getReportForm(Request $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        //$this->authorize('view', $visit);

        $reportData = $this->reportService->getReportFormData($visit);

        return $this->apiResponse(
            'success',
            null,
            null,
            $reportData
        );
    }

    /**
     * Download PDF report for a visit.
     */
    public function downloadReport(Request $request, Ticket $ticket, TicketVisit $visit): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
       // $this->authorize('view', $visit);

        $media = $visit->getFirstMedia('report_pdf');
        
        if (!$media) {
            abort(404, 'Report not found');
        }

        return response()->download($media->getPath(), $media->name);
    }
}