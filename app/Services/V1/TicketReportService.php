<?php

namespace App\Services\V1;

use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\VisitSourceEnum;
use App\Events\TicketCompleted;
use App\Models\ReceivedByOption;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketReportSignature;
use App\Models\TicketVisit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TicketReportService
{
    public function startVisit(Ticket $ticket, int $engineerId): TicketVisit
    {
        return DB::transaction(function () use ($ticket, $engineerId) {
            // Validate engineer assignment
            if ($ticket->assigned_engineer_id !== $engineerId) {
                throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
            }

            if (!$ticket->canBeAccepted()) {
                throw new \InvalidArgumentException('Ticket cannot be started in current status');
            }

            // Update ticket status
            $ticket->update([
                'status' => TicketStatusEnum::IN_VISIT,
                'accepted_at' => now(),
                'visit_started_at' => now(),
            ]);

            // Create or update visit
            $visit = $ticket->visits()->firstOrCreate([
                'visit_no' => 1,
                'engineer_id' => $engineerId,
                'source' => $ticket->isClientRequest() ? VisitSourceEnum::CLIENT_REQUEST : VisitSourceEnum::PERIODIC,
            ], [
                'started_at' => now(),
            ]);

            return $visit;
        });
    }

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

            // Create or update report form
            $reportForm = $visit->reportForm()->updateOrCreate(
                ['ticket_visit_id' => $visit->id],
                $formData
            );

            return $reportForm;
        });
    }

    public function addSignature(TicketVisit $visit, SignatureRoleEnum $role, string $name, $signatureFile): TicketReportSignature
    {
        return DB::transaction(function () use ($visit, $role, $name, $signatureFile) {
            // Check if signature already exists for this role
            $existingSignature = $visit->signatures()->where('signed_by_role', $role)->first();
            
            if ($existingSignature) {
                throw new \InvalidArgumentException("Signature for {$role->value} already exists");
            }

            // Create signature record
            $signature = TicketReportSignature::create([
                'ticket_visit_id' => $visit->id,
                'signed_by_role' => $role,
                'name' => $name,
                'signed_at' => now(),
            ]);

            // Store signature file
            $signature->addMediaFromRequest('signature')
                ->toMediaCollection('signature');

            return $signature;
        });
    }

    public function finishVisit(TicketVisit $visit): Ticket
    {
        return DB::transaction(function () use ($visit) {
            // Validate that all required signatures are present
            if (!$visit->hasAllSignatures()) {
                throw new \InvalidArgumentException('All required signatures must be provided before finishing visit');
            }

            // Validate that report form is complete
            if (!$visit->reportForm || !$visit->reportForm->isComplete()) {
                throw new \InvalidArgumentException('Report form must be complete before finishing visit');
            }

            // Update visit
            $visit->update([
                'ended_at' => now(),
                'is_final' => true,
            ]);

            // Update ticket status
            $ticket = $visit->ticket;
            $ticket->update([
                'status' => TicketStatusEnum::COMPLETED,
                'report_submitted_at' => now(),
                'completed_at' => now(),
            ]);

            // Generate PDF report
            $this->generatePdfReport($visit);

            // Update equipment history cache
            $this->updateEquipmentHistory($ticket);

            // Fire completion event
            event(new TicketCompleted($ticket, $visit));

            return $ticket->fresh();
        });
    }

    public function rejectTicket(Ticket $ticket, int $engineerId, string $reason): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId, $reason) {
            // Validate engineer assignment
            if ($ticket->assigned_engineer_id !== $engineerId) {
                throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
            }

            if (!$ticket->canBeRejected()) {
                throw new \InvalidArgumentException('Ticket cannot be rejected in current status');
            }

            // Update ticket - requeue and clear engineer for immediate reassignment
            $ticket->update([
                'status' => TicketStatusEnum::QUEUED,
                'rejected_at' => now(),
                'reject_reason' => $reason,
                'assigned_engineer_id' => null,
            ]);

            return $ticket->fresh();
        });
    }

    public function acceptTicket(Ticket $ticket, int $engineerId): Ticket
    {
        return DB::transaction(function () use ($ticket, $engineerId) {
            // Validate engineer assignment
            if ($ticket->assigned_engineer_id !== $engineerId) {
                throw new \InvalidArgumentException('Engineer is not assigned to this ticket');
            }

            if (!$ticket->canBeAccepted()) {
                throw new \InvalidArgumentException('Ticket cannot be accepted in current status');
            }

            // Update ticket
            $ticket->update([
                'status' => TicketStatusEnum::ACCEPTED,
                'accepted_at' => now(),
            ]);

            return $ticket->fresh();
        });
    }

    protected function generatePdfReport(TicketVisit $visit): void
    {
        // This will be implemented when we create the PDF service
        // For now, we'll create a placeholder
        $pdfPath = "reports/ticket_{$visit->ticket_id}_visit_{$visit->id}.pdf";
        
        // Store PDF reference in media collection
        $visit->addMediaFromString('PDF Report')
            ->usingName("Ticket {$visit->ticket_id} Report")
            ->usingFileName("ticket_{$visit->ticket_id}_visit_{$visit->id}.pdf")
            ->toMediaCollection('report_pdf');
    }

    protected function updateEquipmentHistory(Ticket $ticket): void
    {
        if (!$ticket->product_serial_id) {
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
        
        if (!$reportForm) {
            return [];
        }

        return [
            'step1' => [
                'received_by' => $reportForm->getReceivedByOptions(),
            ],
            'step2' => [
                'job_completed' => $reportForm->job_completed,
                'instrument_working' => $reportForm->instrument_working,
                'mat_no' => $reportForm->mat_no,
                'description' => $reportForm->description,
                'quantity' => $reportForm->quantity,
            ],
            'step3' => [
                'alarm_code' => $reportForm->alarm_code,
                'alarm_description' => $reportForm->alarm_description,
                'action' => $reportForm->action,
                'note' => $reportForm->note,
            ],
            'signatures' => [
                'engineer' => $visit->getEngineerSignature()?->getSignatureUrl(),
                'instrument_user' => $visit->getInstrumentUserSignature()?->getSignatureUrl(),
            ],
        ];
    }
}
