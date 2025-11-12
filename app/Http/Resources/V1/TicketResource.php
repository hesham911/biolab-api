<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'requested_at' => $this->requested_at?->toISOString(),
            'queued_at' => $this->queued_at?->toISOString(),
            'assigned_at' => $this->assigned_at?->toISOString(),
            'accepted_at' => $this->accepted_at?->toISOString(),
            'report_submitted_at' => $this->report_submitted_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'rejected_at' => $this->rejected_at?->toISOString(),
            'transferred_at' => $this->transferred_at?->toISOString(),
            'archived_at' => $this->archived_at?->toISOString(),
            'reject_reason' => $this->reject_reason,
            'notes' => $this->notes,
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),

            // Relationships
            'customer' => $this->whenLoaded('customer', function () {
                return [
                    'id' => $this->customer->id,
                    'name' => $this->customer->employee->name ?? null,
                    'email' => $this->customer->employee->email ?? null,
                    'organization' => $this->customer->organization->name ?? null,
                ];
            }),

            'product_serial' => $this->whenLoaded('productSerial', function () {
                return [
                    'id' => $this->productSerial->id,
                    'serial_number' => $this->productSerial->serial_number,
                    'product' => [
                        'id' => $this->productSerial->product->id ?? null,
                        'name' => $this->productSerial->product->name ?? null,
                        'model' => $this->productSerial->product->model ?? null,
                    ],
                ];
            }),

            'assigned_branch' => $this->whenLoaded('assignedBranch', function () {
                return [
                    'id' => $this->assignedBranch->id,
                    'name' => $this->assignedBranch->name_en,
                    'address' => $this->assignedBranch->address_en,
                ];
            }),

            'assigned_engineer' => $this->whenLoaded('assignedEngineer', function () {
                return [
                    'id' => $this->assignedEngineer->id,
                    'name' => $this->assignedEngineer->employee->name ?? null,
                    'email' => $this->assignedEngineer->employee->email ?? null,
                ];
            }),

            'client_request_details' => $this->whenLoaded('clientRequestDetails', function () {
                return [
                    'alarm_code' => $this->clientRequestDetails->alarm_code,
                    'alarm_message' => $this->clientRequestDetails->alarm_message,
                    'order_type' => $this->clientRequestDetails->order_type,
                    'client_attachments' => $this->when($this->relationLoaded('media'), function () {
                        return $this->getMedia('attachments')->map(function ($media) {
                            $data = [
                                'id' => $media->id,
                                'name' => $media->name,
                                'file_name' => $media->file_name,
                                'mime_type' => $media->mime_type,
                                'size' => $media->size,
                                'url' => $media->getUrl(),
                            ];

                            // Add thumbnail URL for images
                            if (str_starts_with($media->mime_type, 'image/')) {
                                $data['thumbnail_url'] = $media->getUrl('thumb');
                            }

                            return $data;
                        });
                    }),
                ];
            }),

            'visits' => $this->whenLoaded('visits', function () {
                return $this->visits->map(function ($visit) {
                    return [
                        'id' => $visit->id,
                        'visit_no' => $visit->visit_no,
                        'source' => $visit->source->value,
                        'scheduled_for' => $visit->scheduled_for?->toISOString(),
                        'started_at' => $visit->started_at?->toISOString(),
                        'ended_at' => $visit->ended_at?->toISOString(),
                        'is_final' => $visit->is_final,
                        'duration_minutes' => $visit->getDurationInMinutes(),
                        'engineer' => $visit->engineer->employee->name ?? null,

                        'attachment' => $visit->when($visit->relationLoaded('media'), function () use($visit) {
                            return $visit->getMedia('report_pdf')->map(function ($media) {

                                $data = [
                                    'id' => $media->id,
                                    'name' => $media->name,
                                    'file_name' => $media->file_name,
                                    'mime_type' => $media->mime_type,
                                    'size' => $media->size,
                                    'url' => $media->getUrl(),
                                ];

                                // Add thumbnail URL for images
                                if (str_starts_with($media->mime_type, 'image/')) {
                                    $data['thumbnail_url'] = $media->getUrl('thumb');
                                }

                                return $data;
                            });
                        }),
                        // هنا التعديل
                        'report_form' => $visit->reportForm ? [
                            'id' => $visit->reportForm->id,
                            'is_complete' => $visit->reportForm->isComplete(),

                            // الخطوة 1
                            'received_by' => $visit->reportForm->received_by,
                            'received_by_options' => $visit->reportForm->getReceivedByOptions(),

                            // الخطوة 2
                            'job_completed' => $visit->reportForm->job_completed,
                            'instrument_working' => $visit->reportForm->instrument_working,

                            // بيانات الأعطال
                            'alarm_code' => $visit->reportForm->alarm_code,
                            'alarm_description' => $visit->reportForm->alarm_description,
                            'action' => $visit->reportForm->action,
                            'actions_taken' => $visit->reportForm->actions_taken,
                            'actions_list' => $visit->reportForm->getActionsList(),

                            // المواد المستخدمة
                            'mat_no' => $visit->reportForm->mat_no,
                            'description' => $visit->reportForm->description,
                            'quantity' => $visit->reportForm->quantity,
                            'materials_used' => $visit->reportForm->materials_used,
                            'materials_summary' => $visit->reportForm->getMaterialsSummary(),

                            // الخاتمة / النتيجة
                            'work_summary' => $visit->reportForm->work_summary,
                            'completion_outcome' => $visit->reportForm->completion_outcome,
                            'revisit_required' => $visit->reportForm->revisit_required,
                            'revisit_reason' => $visit->reportForm->revisit_reason,
                            'awaiting_spares' => $visit->reportForm->awaiting_spares,
                            'spares_list' => $visit->reportForm->spares_list,
                            'service_rating' => $visit->reportForm->service_rating,
                            'customer_feedback' => $visit->reportForm->customer_feedback,
                            'note' => $visit->reportForm->note,
                        ] : null,

                        'signatures' => $visit->signatures->map(function ($signature) {
                            return [
                                'role' => $signature->signed_by_role->value,
                                'name' => $signature->name,
                                'signed_at' => $signature->signed_at->toISOString(),
                            ];
                        }),
                    ];
                });
            }),


            'transfers' => $this->whenLoaded('transfers', function () {
                return $this->transfers->map(function ($transfer) {
                    return [
                        'id' => $transfer->id,
                        'from_branch' => $transfer->fromBranch->name_en,
                        'to_branch' => $transfer->toBranch->name_en,
                        'reason' => $transfer->reason,
                        'transferred_by' => $transfer->transferredBy->name,
                        'transferred_at' => $transfer->created_at->toISOString(),
                    ];
                });
            }),

            // Computed fields
            'can_be_assigned' => $this->canBeAssigned(),
            'can_be_accepted' => $this->canBeAccepted(),
            'can_be_rejected' => $this->canBeRejected(),
            'can_be_transferred' => $this->canBeTransferred(),
            'is_client_request' => $this->isClientRequest(),
            'is_periodic' => $this->isPeriodic(),
            'is_archived' => $this->isArchived(),
            'has_open_visit' => $this->hasOpenVisit(),
            'current_visit' => $this->when($this->relationLoaded('visits'), function () {
                $currentVisit = $this->getCurrentVisit();
                return $currentVisit ? [
                    'id' => $currentVisit->id,
                    'visit_no' => $currentVisit->visit_no,
                    'started_at' => $currentVisit->started_at?->toISOString(),
                ] : null;
            }),
            'open_visit' => $this->when($this->relationLoaded('visits'), function () {
                $openVisit = $this->getOpenVisit();
                return $openVisit ? [
                    'id' => $openVisit->id,
                    'visit_no' => $openVisit->visit_no,
                    'source' => $openVisit->source->value,
                    'started_at' => $openVisit->started_at?->toISOString(),
                ] : null;
            }),
        ];
    }
}