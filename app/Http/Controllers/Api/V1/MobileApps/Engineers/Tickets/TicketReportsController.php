<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Enum\SignatureRoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\AcceptTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\RejectTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\SubmitReportFormRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\AddSignatureRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketReportService;
use App\Services\V1\TicketStateService;
use App\Services\V1\VisitService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Validator;

class TicketReportsController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private TicketReportService $reportService,
        private TicketStateService $stateService,
        private VisitService $visitService
    ) {
        //
    }

    /**
     * Accept a ticket.
     */
    public function accept(AcceptTicketRequest $request, Ticket $ticket): JsonResponse
    {

        $user = $request->user();
        $engineer = $user->employable;

        $acceptedTicket = $this->reportService->acceptTicket($ticket, $engineer->id);
        
        // Load visits to include newly created visit
        $acceptedTicket->load(['visits.reportForm', 'visits.signatures']);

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

        $user = $request->user();
        $engineer = $user->employable;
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
     * Submit report form for a visit.
     */
    public function submitReportForm(SubmitReportFormRequest $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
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
        $data = $request->validated();
        try {
            $signature = $this->reportService->addSignature(
                $visit,
                SignatureRoleEnum::CUSTOMER,
                $data['name'],
                $request->file('signature'),
                'engineer_app',
                $data['rating'],
                $data['rating_note'] ?? null
            );

            return $this->apiResponse(
                'success',
                'Signature added successfully',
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
     * Finish a visit.
     */
    public function finishVisit(Request $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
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

    /**
     * Create a revisit for a ticket
     */
    public function createRevisit(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        try {
            $actor = $user instanceof \App\Models\User ? $user : null;
            $visit = $this->visitService->createRevisit($ticket, $engineer, $actor);

            return $this->apiResponse(
                'success',
                'Revisit created successfully',
                null,
                [
                    'visit' => $visit,
                    'ticket' => new TicketResource($ticket->fresh()),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return $this->apiResponse(
                'error',
                $e->getMessage(),
                null,
                null,
                409
            );
        }
    }

    /**
     * Mark visit as requiring revisit
     */
    public function markRevisit(Request $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse('Validation failed', $validator->errors());
        }

        $visit = $this->visitService->markRevisitRequired($visit, $request->input('reason'));

        return $this->apiResponse(
            'success',
            'Visit marked as requiring revisit',
            null,
            ['visit' => $visit]
        );
    }

    /**
     * Request transfer of ticket to another engineer
     */
    public function requestTransfer(Request $request, Ticket $ticket): JsonResponse
    {
        $user = $request->user();
        $engineer = $user->employable;

        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse('Validation failed', $validator->errors());
        }

        // Verify engineer is assigned to this ticket
        if ($ticket->assigned_engineer_id !== $engineer->id) {
            return $this->apiResponse(
                'error',
                'You are not assigned to this ticket',
                null,
                null,
                403
            );
        }

        try {
            // Transfer ticket back to dashboard
            $ticket = $this->stateService->onTransfer(
                $ticket,
                $engineer->id,
                $request->input('reason'),
                $user
            );

            return $this->apiResponse(
                'success',
                'Ticket transferred successfully',
                null,
                new TicketResource($ticket),
                200
            );
        } catch (\InvalidArgumentException $e) {
            return $this->apiResponse('error', $e->getMessage(), null, null, 409);
        }
    }

    /**
     * Get timeline (status logs + visits summary) for a ticket
     */
    public function timeline(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        // Load timeline entries
        $timeline = $ticket->timeline()
            ->with('actionBy')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($entry) {
                return [
                    'type' => 'status_change',
                    'status_from' => $entry->status_from,
                    'status_to' => $entry->status_to,
                    'action_by' => $entry->actionBy ? [
                        'type' => class_basename($entry->action_by_type),
                        'id' => $entry->action_by_id,
                        'name' => $entry->actionBy->name ?? 'Unknown',
                    ] : null,
                    'notes' => $entry->notes,
                    'timestamp' => $entry->created_at->toISOString(),
                ];
            });

        // Load visits summary
        $visits = $ticket->visits()
            ->with(['engineer.employee', 'signatures', 'reportForm'])
            ->orderBy('visit_no', 'asc')
            ->get()
            ->map(function ($visit) {
                return [
                    'type' => 'visit',
                    'visit_no' => $visit->visit_no,
                    'source' => $visit->source->value,
                    'engineer' => [
                        'id' => $visit->engineer->id,
                        'name' => $visit->engineer->employee->name ?? 'Unknown',
                    ],
                    'started_at' => $visit->started_at?->toISOString(),
                    'ended_at' => $visit->ended_at?->toISOString(),
                    'is_final' => $visit->is_final,
                    'has_report' => $visit->reportForm !== null,
                    'signature' => $visit->signatures->first() ? [
                        'name' => $visit->signatures->first()->name,
                        'rating' => $visit->signatures->first()->rating,
                        'rating_note' => $visit->signatures->first()->rating_note,
                        'signed_at' => $visit->signatures->first()->signed_at->toISOString(),
                    ] : null,
                    'pdf_url' => $visit->getFirstMedia('report_pdf')?->getUrl(),
                ];
            });

        // Load actions (reject/transfer)
        $actions = $ticket->actions()
            ->with('creator')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($action) {
                return [
                    'type' => 'action',
                    'action_type' => $action->type,
                    'reason' => $action->reason,
                    'created_by' => [
                        'id' => $action->creator->id,
                        'name' => $action->creator->name ?? 'Unknown',
                    ],
                    'timestamp' => $action->created_at->toISOString(),
                ];
            });

        // Merge and sort by timestamp (convert to collections first)
        $allEvents = $timeline
            ->merge(collect($visits))
            ->merge(collect($actions))
            ->sortBy(function ($item) {
                return $item['timestamp'] ?? $item['started_at'] ?? null;
            })->values();

        return $this->apiResponse(
            'success',
            null,
            null,
            ['timeline' => $allEvents]
        );
    }

    /**
     * Archive or unarchive a ticket
     */
    public function archive(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        $validator = Validator::make($request->all(), [
            'archived' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationApiResponse('Validation failed', $validator->errors());
        }

        $ticket->update([
            'archived_at' => $request->input('archived') ? now() : null,
        ]);

        return $this->apiResponse(
            'success',
            $request->input('archived') ? 'Ticket archived' : 'Ticket unarchived',
            null,
            new TicketResource($ticket->fresh())
        );
    }
}