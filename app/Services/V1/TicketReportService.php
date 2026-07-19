<?php

namespace App\Services\V1;

use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\VisitSourceEnum;
use App\Events\TicketCompleted;
use App\Events\TicketStatusChanged;
use App\Jobs\SendWhatsAppOnEngineerSignatureJob;
use App\Models\ReceivedByOption;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketReportSignature;
use App\Models\TicketVisit;
use App\Notifications\V1\Tickets\TicketEventNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TicketReportService
{
    public function __construct(
        private TicketStateService $stateService,
        private VisitService $visitService,
        private PdfReportService $pdfService
    ) {}

    public function submitReportForm(TicketVisit $visit, array $formData): TicketReportForm
    {
        return DB::transaction(function () use ($visit, $formData) {
            // Validate received by options if provided
            if (isset($formData['received_by']) && is_array($formData['received_by'])) {
                $validOptions = ReceivedByOption::whereIn('id', $formData['received_by'])
                    ->where('is_active', true)
                    ->pluck('id')
                    ->toArray();

                if (count($validOptions) !== count($formData['received_by'])) {
                    throw new \InvalidArgumentException('Invalid received by options provided');
                }
            }

            // Map canonical materials input to storage.
            //  - key absent            => preserve existing materials_used
            //  - materials: []         => clear (materials_used = null)
            //  - materials: [ ... ]    => replace with normalized array
            if (array_key_exists('materials', $formData)) {
                $materials = TicketReportForm::normalizeMaterials($formData['materials'] ?? []);
                $formData['materials_used'] = empty($materials) ? null : $materials;
                unset($formData['materials']);
            }

            // Create or update report form
            $reportForm = $visit->reportForm()->updateOrCreate(
                ['ticket_visit_id' => $visit->id],
                $formData
            );

            // 1) Generate/refresh PDF immediately upon report submit (signatures will be embedded later)
            $this->regeneratePdfReport($visit);

            // 2) Transition ticket to need_signature regardless of completeness (signature is the only missing piece)
            $ticket = $visit->ticket;
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $this->stateService->onFinishVisit($ticket, $visit, $reportForm, $actor);

            return $reportForm;
        });
    }

    public function addSignature(
        TicketVisit $visit,
        SignatureRoleEnum $role,
        string $name,
        UploadedFile $signatureFile,
        string $source,
        ?int $rating = null,
        ?string $ratingNote = null
    ): TicketReportSignature {
        $signatures = $this->addSignatures($visit, [[
            'role' => $role,
            'name' => $name,
            'file' => $signatureFile,
            'rating' => $rating,
            'rating_note' => $ratingNote,
        ]], $source);

        return $signatures[$role->value];
    }

    /**
     * Record one or more signatures for a visit in a single atomic operation.
     *
     * Every precondition is checked before anything is written, so a request
     * carrying both a customer and an engineer signature can never persist one
     * and fail the other. The downstream side effects (status transition, PDF
     * regeneration, WhatsApp) run once for the batch rather than once per
     * signature.
     *
     * @param  array<int, array{role: SignatureRoleEnum, name: string, file: UploadedFile, rating?: ?int, rating_note?: ?string}>  $signatures
     * @return array<string, TicketReportSignature> keyed by role value
     */
    public function addSignatures(TicketVisit $visit, array $signatures, string $source): array
    {
        return DB::transaction(function () use ($visit, $signatures, $source) {
            // ── Guard everything up front: no partial writes ─────────────────
            $report = $visit->reportForm;
            if (! $report) {
                throw new \InvalidArgumentException('Visit must have a report form before adding signature');
            }

            $seen = [];
            foreach ($signatures as $input) {
                $role = $input['role'];

                if (isset($seen[$role->value])) {
                    throw new \InvalidArgumentException('Duplicate signature role in the same request');
                }
                $seen[$role->value] = true;

                if ($visit->signatures()->where('signed_by_role', $role)->exists()) {
                    throw new \InvalidArgumentException('تم التوقيع سابقًا على هذه الزيارة لهذا الدور');
                }

                // Rating is customer feedback only; engineer signatures pass null.
                $rating = $input['rating'] ?? null;
                if ($rating !== null && ($rating < 1 || $rating > 5)) {
                    throw new \InvalidArgumentException('Rating must be between 1 and 5 stars');
                }
            }

            // ── Write ────────────────────────────────────────────────────────
            $created = [];
            foreach ($signatures as $input) {
                $signature = TicketReportSignature::create([
                    'ticket_visit_id' => $visit->id,
                    'signed_by_role' => $input['role'],
                    'name' => $input['name'],
                    'source' => $source,
                    'rating' => $input['rating'] ?? null,
                    'rating_note' => $input['rating_note'] ?? null,
                    'signed_at' => now(),
                ]);

                $signature->addMedia($input['file'])
                    ->toMediaCollection('signature');

                $created[$input['role']->value] = $signature;
            }

            // ── Side effects, once for the whole batch ───────────────────────
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $ticket = $this->stateService->onSignatureAdded($visit->ticket, $visit, $report, $actor);

            // Regenerate the PDF after every signature is on record so a
            // combined submission renders both images in one pass.
            $this->regeneratePdfReport($visit->fresh());

            foreach (array_keys($created) as $roleValue) {
                if ($roleValue === SignatureRoleEnum::ENGINEER->value) {
                    // Notify customer that engineer has signed (in addition to WhatsApp job if enabled)
                    if ($ticket->customer) {
                        $ticket->customer->notify(new TicketEventNotification($ticket, 'engineer_signed'));
                    }
                } elseif ($roleValue === SignatureRoleEnum::CUSTOMER->value) {
                    // Notify assigned engineer that customer has signed
                    if ($ticket->assignedEngineer) {
                        $ticket->assignedEngineer->notify(new TicketEventNotification($ticket, 'customer_signed'));
                    }
                }
            }

            // If signature came from engineer app and engineer has WhatsApp enabled,
            // send WhatsApp notification immediately
            if ($source === 'engineer_app' && $visit->engineer->whatsapp_notifications) {
                SendWhatsAppOnEngineerSignatureJob::dispatchSync($visit->ticket);
            }

            return $created;
        });
    }

    /**
     * Regenerate PDF report for a visit
     */
    private function regeneratePdfReport(TicketVisit $visit): void
    {
        $ticket = $visit->ticket;

        // Delete old PDF if exists
        $visit->clearMediaCollection('report_pdf');

        // Generate new PDF with signatures
        $pdfPath = $this->pdfService->generateTicketReport($ticket, $visit);

        // Store new PDF in media collection
        $visit->addMedia($pdfPath)
            ->usingName("Ticket {$ticket->id} Visit {$visit->visit_no} Report")
            ->usingFileName("ticket_{$ticket->id}_visit_{$visit->visit_no}.pdf")
            ->toMediaCollection('report_pdf');
    }

    public function finishVisit(TicketVisit $visit): Ticket
    {
        return DB::transaction(function () use ($visit) {
            // Validate that report form is complete
            if (! $visit->reportForm || ! $visit->reportForm->isComplete()) {
                throw new \InvalidArgumentException('Report form must be complete before finishing visit');
            }

            // Note: Signatures are not required to finish visit anymore
            // PDF will be regenerated when signatures are added later

            $report = $visit->reportForm;
            $ticket = $visit->ticket;

            // Update visit - mark as final if job is completed and no revisit needed
            $isFinal = $report->job_completed && ! $report->revisit_required && ! $report->awaiting_spares;

            $visit->update([
                'ended_at' => now(),
                'is_final' => $isFinal,
            ]);

            // Generate PDF report always (before state transition)
            $pdfPath = $this->pdfService->generateTicketReport($ticket, $visit);

            // Store PDF in media collection
            $visit->addMedia($pdfPath)
                ->usingName("Ticket {$ticket->id} Visit {$visit->visit_no} Report")
                ->usingFileName("ticket_{$ticket->id}_visit_{$visit->visit_no}.pdf")
                ->toMediaCollection('report_pdf');

            // Use TicketStateService to compute and transition to next status
            $actor = Auth::user();

            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $ticket = $this->stateService->onFinishVisit($ticket, $visit, $report, $actor);

            // Update equipment history cache
            $this->updateEquipmentHistory($ticket);

            // Fire completion event ONLY if ticket is now completed
            if ($ticket->status === TicketStatusEnum::COMPLETE) {
                event(new TicketCompleted($ticket, $visit));
            }

            return $ticket->fresh();
        });
    }

    public function rejectTicket(Ticket $ticket, int $engineerId, string $reason): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId, $reason) {
            // Capture old status for notification
            $oldStatus = $ticket->status?->value ?? null;

            // Validate engineer assignment
            if ($ticket->assigned_engineer_id !== $engineerId) {
                throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
            }

            if (! $ticket->canBeRejected()) {
                throw new \InvalidArgumentException('Ticket cannot be rejected in current status');
            }

            // Update ticket - requeue and clear engineer for immediate reassignment
            $ticket->update([
                'status' => TicketStatusEnum::REJECT,
                'rejected_at' => now(),
                'reject_reason' => $reason,
                'assigned_engineer_id' => null,
            ]);

            $ticket->refresh();

            // Fire status changed event for dashboard notifications (if we had a previous status)
            if ($oldStatus !== null) {
                event(new TicketStatusChanged($ticket, $oldStatus, TicketStatusEnum::REJECT->value));
            }

            return $ticket;
        });
    }

    public function acceptTicket(Ticket $ticket, int $engineerId): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId) {
            $engineer = \App\Models\Engineer::findOrFail($engineerId);

            // Use TicketStateService for state transition
            $actor = Auth::user();
            $actor = $actor instanceof \App\Models\User ? $actor : null;
            $ticket = $this->stateService->onAccept($ticket, $engineerId, $actor);

            // Create TicketVisit for client_request tickets only
            if ($ticket->isClientRequest()) {
                $source = VisitSourceEnum::CLIENT_REQUEST;
                $this->visitService->createFirstVisit($ticket, $engineer, $source);
            }

            return $ticket->fresh();
        });
    }

    protected function updateEquipmentHistory(Ticket $ticket): void
    {
        if (! $ticket->product_serial_id) {
            return;
        }

        $history = \App\Models\EquipmentHistoryCache::firstOrCreate([
            'product_serial_id' => $ticket->product_serial_id,
        ]);

        $history->updateMetrics();
    }

    public function getReportFormData(TicketVisit $visit): array
    {
        $reportForm = $visit->reportForm;

        if (! $reportForm) {
            return [];
        }

        return [
            'step1' => [
                'received_by' => $reportForm->getReceivedByOptions(),
            ],
            'step2' => [
                'job_completed' => $reportForm->job_completed,
                'instrument_working' => $reportForm->instrument_working,
                'materials' => $reportForm->getMaterialsSummary(),
            ],
            'step3' => [
                'alarm_code' => $reportForm->alarm_code,
                'alarm_description' => $reportForm->alarm_description,
                'action' => $reportForm->action,
                'note' => $reportForm->note,
            ],
            'signatures' => [
                'engineer' => $visit->getEngineerSignature()?->getSignatureUrl(),
                'customer' => $visit->getInstrumentUserSignature()?->getSignatureUrl(),
            ],
        ];
    }
}
