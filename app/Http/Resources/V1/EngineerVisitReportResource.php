<?php

namespace App\Http\Resources\V1;

use App\Enum\SignatureRoleEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EngineerVisitReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ticket = $this->ticket;
        
        return [
            'visit_id' => $this->id,
            'visit_no' => $this->visit_no,
            'ticket_id' => $this->ticket_id,
            'ticket_type' => $ticket->type->value,
            'ticket_status' => $ticket->status->value,
            'is_final' => $this->is_final,
            
            // Customer information
            'customer' => [
                'id' => $ticket->customer->id,
                'name' => $ticket->customer->employee->name ?? null,
            ],
            
            // Product/Equipment information
            'product' => [
                'id' => $ticket->productSerial->product->id ?? null,
                'name' => $ticket->productSerial->product->name ?? null,
                'model' => $ticket->productSerial->product->model ?? null,
                'serial_number' => $ticket->productSerial->serial_number ?? null,
            ],
            
            // Branch information
            'branch' => $this->when($ticket->assignedBranch, [
                'id' => $ticket->assignedBranch->id ?? null,
                'name' => $ticket->assignedBranch->name_en ?? $ticket->assignedBranch->name_ar ?? null,
            ]),
            
            // Visit timing
            'scheduled_for' => $this->scheduled_for?->toISOString(),
            'started_at' => $this->started_at?->toISOString(),
            'ended_at' => $this->ended_at?->toISOString(),
            'duration_minutes' => $this->getDurationInMinutes(),
            
            // Signature status
            'has_engineer_signature' => (bool) $this->signatures()
                ->where('signed_by_role', SignatureRoleEnum::ENGINEER)
                ->exists(),
            'has_client_signature' => (bool) $this->signatures()
                ->where('signed_by_role', SignatureRoleEnum::INSTRUMENT_USER)
                ->exists(),
            
            // Report form completion status and extended data
            'report_form_complete' => $this->reportForm ? $this->reportForm->isComplete() : false,
            'report_form' => $this->when($this->reportForm, function () {
                return [
                    'job_completed' => $this->reportForm->job_completed,
                    'instrument_working' => $this->reportForm->instrument_working,
                    'work_summary' => $this->reportForm->work_summary,
                    'materials' => $this->reportForm->getMaterialsSummary(),
                    'actions' => $this->reportForm->getActionsList(),
                    'revisit_required' => $this->reportForm->revisit_required,
                    'revisit_reason' => $this->reportForm->revisit_reason,
                    'awaiting_spares' => $this->reportForm->awaiting_spares,
                    'spares_list' => $this->reportForm->spares_list,
                    'completion_outcome' => $this->reportForm->completion_outcome,
                    'service_rating' => $this->reportForm->service_rating,
                    'customer_feedback' => $this->reportForm->customer_feedback,
                ];
            }),
            
            // PDF download URL
            'download_url' => $this->getFirstMedia('report_pdf')?->getUrl(),
            'pdf_available' => (bool) $this->getFirstMedia('report_pdf'),
            
            // Timestamps
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}

