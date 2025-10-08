<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketReportForm extends Model
{
    protected $fillable = [
        'ticket_visit_id',
        'received_by',
        'job_completed',
        'instrument_working',
        'mat_no',
        'description',
        'quantity',
        'alarm_code',
        'alarm_description',
        'action',
        'note',
    ];

    protected $casts = [
        'received_by' => 'array',
        'job_completed' => 'boolean',
        'instrument_working' => 'boolean',
        'quantity' => 'integer',
    ];

    public function ticketVisit(): BelongsTo
    {
        return $this->belongsTo(TicketVisit::class);
    }

    // Helper methods
    public function getReceivedByOptions(): array
    {
        if (!$this->received_by) {
            return [];
        }

        return ReceivedByOption::whereIn('id', $this->received_by)
            ->where('is_active', true)
            ->get(['label_en','label_ar'])
            ->map(function ($opt) {
                return [
                    'en' => $opt->label_en ?? $opt->label,
                    'ar' => $opt->label_ar ?? $opt->label,
                ];
            })
            ->toArray();
    }

    public function isStep1Complete(): bool
    {
        return !empty($this->received_by);
    }

    public function isStep2Complete(): bool
    {
        return $this->job_completed !== null && $this->instrument_working !== null;
    }

    public function isStep3Complete(): bool
    {
        return !empty($this->alarm_code) && !empty($this->action);
    }

    public function isComplete(): bool
    {
        return $this->isStep1Complete() && $this->isStep2Complete() && $this->isStep3Complete();
    }
}