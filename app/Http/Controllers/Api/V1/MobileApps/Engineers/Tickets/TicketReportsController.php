<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\AcceptTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\AddSignatureRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\RejectTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\SubmitReportFormRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\TicketReportService;
use App\Services\V1\TicketStateService;
use App\Services\V1\VisitService;
use App\Trait\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
                // Return the fresh ticket reflecting the new need_signature status
                'ticket' => new TicketResource($ticket->fresh()),
            ]
        );
    }

    /**
     * Add signatures to a visit from the engineer's device.
     *
     * The main mobile flow submits both signatures in one request
     * (customer_name/customer_signature + engineer_name/engineer_signature),
     * which are saved atomically — either both land or neither does.
     *
     * The legacy single-signature payload (name + signature, with an optional
     * signed_by_role defaulting to CUSTOMER) is still accepted so existing
     * mobile builds keep working.
     */
    public function addSignature(AddSignatureRequest $request, Ticket $ticket, TicketVisit $visit): JsonResponse
    {
        // Record-level authorization: only the assigned engineer may sign this
        // ticket. The authenticated engineer may submit the engineer signature,
        // the customer signature captured on their device, or both together.
        if (! Gate::forUser($request->user())->allows('submitSignatureAsEngineer', $ticket)) {
            return $this->apiResponse(
                'error',
                __('tickets.authorization.engineer_not_assigned'),
                [__('tickets.authorization.engineer_not_assigned')],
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
            if ($request->isCombined()) {
                $signatures = $this->reportService->addSignatures(
                    $visit,
                    $request->combinedSignatures(),
                    'engineer_app'
                );

                return $this->apiResponse(
                    'success',
                    $this->reportService->pdfRegenerationWarning() ?? 'Signatures added successfully',
                    null,
                    [
                        'signatures' => $signatures,
                        'ticket' => new TicketResource($ticket->fresh()),
                    ], status: 200
                );
            }

            $signature = $this->reportService->addSignature(
                $visit,
                $request->signedByRole(),
                $data['name'],
                $request->file('signature'),
                'engineer_app',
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
                ], status: 200
            );
        } catch (\InvalidArgumentException $e) {
            return $this->validationApiResponse('error', $e->getMessage(), 409);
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
        // $this->authorize('view', $visit);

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

        // Self-healing: if an earlier post-commit regeneration failed, the
        // stored PDF may predate the latest signature. Regenerate on demand
        // (idempotent, advisory-lock protected). A failure here leaves the
        // previous PDF in place and staleness still reported, so we never hide a
        // repeated failure and never hard-fail the download.
        $this->reportService->ensureReportPdfCurrent($visit);

        $media = $visit->fresh()->getFirstMedia('report_pdf');

        if (! $media) {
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
            'reason' => 'required|string',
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
    public function timeline(Request $request, Ticket $ticket): \Illuminate\Http\JsonResponse
    {
        // 1) Auth
        $this->authorize('view', $ticket);

        // 2) Status changes -> أحداث تغيير الحالة
        $statusEvents = $ticket->timeline()
            ->with('actionBy')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($entry) {
                return [
                    'id' => (string) $entry->getKey(),
                    'type' => 'status_change',
                    'status_from' => $entry->status_from,
                    'status_to' => $entry->status_to,
                    'action_by' => $entry->actionBy ? [
                        'type' => class_basename($entry->action_by_type),
                        'id' => $entry->action_by_id,
                        'name' => $entry->actionBy->name ?? 'Unknown',
                    ] : null,
                    'notes' => $entry->notes,
                    // مفتاح زمني موحّد لكل الأحداث
                    'occurred_at' => $entry->created_at?->toISOString(),
                ];
            })
            ->values();

        // 3) Visits -> الزيارات + التقرير + التوقيع + PDF
        $visitEvents = $ticket->visits()
            ->with([
                'engineer.employee',
                // مبدئياً signatures hasMany — بنستعمل أول توقيع
                'signatures',
                'reportForm',
                // لو Spatie Media Library: حمّل media لتفادي N+1 على getFirstMedia
                'media',
            ])
            ->orderBy('visit_no', 'asc')
            ->get()
            ->map(function ($visit) {
                $sig = $visit->signatures->first(); // إن حوّلتها hasOne لاحقاً استبدلها بـ $visit->signature
                $pdf = $visit->getFirstMedia('report_pdf');

                return [
                    'id' => (string) $visit->getKey(),
                    'type' => 'visit',
                    'visit_no' => $visit->visit_no,
                    'source' => $visit->source->value ?? (string) $visit->source,
                    'engineer' => [
                        'id' => $visit->engineer?->id,
                        'name' => $visit->engineer?->employee?->name ?? 'Unknown',
                    ],
                    'started_at' => $visit->started_at?->toISOString(),
                    'ended_at' => $visit->ended_at?->toISOString(),
                    'is_final' => (bool) $visit->is_final,
                    'has_report' => ! is_null($visit->reportForm),
                    'signature' => $sig ? [
                        'name' => $sig->name,
                        'rating' => $sig->rating,
                        'rating_note' => $sig->rating_note,
                        'signed_at' => $sig->signed_at?->toISOString(),
                    ] : null,
                    'pdf_url' => $pdf?->getUrl(),
                    // موحّد للفرز الزمني
                    'occurred_at' => $visit->started_at?->toISOString() ?? $visit->created_at?->toISOString(),
                ];
            })
            ->values();

        // 4) Actions -> إجراءات الرفض/النقل
        $actionEvents = $ticket->actions()
            ->with('creator')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($action) {
                return [
                    'id' => (string) $action->getKey(),
                    'type' => 'action',
                    'action_type' => $action->type,
                    'reason' => $action->reason,
                    'created_by' => [
                        'id' => $action->creator?->id,
                        'name' => $action->creator?->name ?? 'Unknown',
                    ],
                    'occurred_at' => $action->created_at?->toISOString(),
                ];
            })
            ->values();

        // 5) Merge + sort (استخدم Support\Collection لتفادي getKey على arrays)
        $events = collect()
            ->merge($statusEvents)
            ->merge($visitEvents)
            ->merge($actionEvents)
            ->filter(fn ($e) => ! empty($e['occurred_at'])) // ضمان وجود وقت
            ->sortBy('occurred_at')
            ->values();

        // 6) Unified response
        return $this->apiResponse(
            statusMessage: 'success',
            message: null,
            errors: null,
            data: ['timeline' => $events]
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
