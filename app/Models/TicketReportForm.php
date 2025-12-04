<?php

namespace App\Models;

use App\Enum\InstrumentWorkingStatusEnum;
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
        'work_summary',
        'actions_taken',
        'materials_used',
        'revisit_required',
        'revisit_reason',
        'awaiting_spares',
        'spares_list',
        'completion_outcome',
        'service_rating',
        'customer_feedback',
    ];

    protected $casts = [
        'received_by' => 'array',
        'job_completed' => 'boolean',
        'instrument_working' => InstrumentWorkingStatusEnum::class,
        'quantity' => 'integer',
        'actions_taken' => 'array',
        'materials_used' => 'array',
        'revisit_required' => 'boolean',
        'awaiting_spares' => 'boolean',
        'spares_list' => 'array',
        'service_rating' => 'integer',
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
            ->get(['options_en','options_ar'])
            ->map(function ($opt) {
                return [
                    'en' => $opt->options_en ?? $opt->options,
                    'ar' => $opt->options_ar ?? $opt->options,
                    'options' => $opt->options,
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

    // Material helpers - map legacy fields and new fields
    public function getMaterialsSummary(): array
    {
        $materials = [];

        // Add from legacy fields if present
        if ($this->mat_no || $this->description) {
            $materials[] = [
                'part_no' => $this->mat_no,
                'description' => $this->description,
                'qty' => $this->quantity ?? 1,
            ];
        }

        // Add from JSON field
        if ($this->materials_used && is_array($this->materials_used)) {
            foreach ($this->materials_used as $material) {
                $materials[] = $material;
            }
        }

        return $materials;
    }

    public function setMaterialsFromArray(array $materials): void
    {
        // Store in JSON field
        $this->materials_used = $materials;

        // Also set first material to legacy fields for backward compatibility
        if (!empty($materials)) {
            $first = $materials[0];
            $this->mat_no = $first['part_no'] ?? null;
            $this->description = $first['description'] ?? null;
            $this->quantity = $first['qty'] ?? 1;
        }
    }

    // Actions helpers
    public function getActionsList(): array
    {
        $actions = [];

        // Add from legacy field
        if ($this->action) {
            $actions[] = $this->action;
        }

        // Add from JSON field
        if ($this->actions_taken && is_array($this->actions_taken)) {
            foreach ($this->actions_taken as $action) {
                if (!in_array($action, $actions)) {
                    $actions[] = $action;
                }
            }
        }

        return $actions;
    }

    public function setActionsFromArray(array $actions): void
    {
        // Store in JSON field
        $this->actions_taken = $actions;

        // Also set first action to legacy field for backward compatibility
        if (!empty($actions)) {
            $this->action = $actions[0];
        }
    }
}