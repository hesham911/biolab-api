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
        'actions_taken' => 'array',
        'materials_used' => 'array',
        'revisit_required' => 'boolean',
        'awaiting_spares' => 'boolean',
        'spares_list' => 'array',
        'service_rating' => 'integer',
    ];

    /**
     * Canonical material keys stored inside `materials_used`.
     */
    public const MATERIAL_KEYS = ['part_no', 'manufacturing_no', 'description', 'qty'];

    public function ticketVisit(): BelongsTo
    {
        return $this->belongsTo(TicketVisit::class);
    }

    // Helper methods
    public function getReceivedByOptions(): array
    {
        if (! $this->received_by) {
            return [];
        }

        return ReceivedByOption::whereIn('id', $this->received_by)
            ->where('is_active', true)
            ->get(['options_en', 'options_ar'])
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
        return ! empty($this->received_by);
    }

    public function isStep2Complete(): bool
    {
        return $this->job_completed !== null && $this->instrument_working !== null;
    }

    public function isStep3Complete(): bool
    {
        return ! empty($this->alarm_code) && ! empty($this->action);
    }

    public function isComplete(): bool
    {
        return $this->isStep1Complete() && $this->isStep2Complete() && $this->isStep3Complete();
    }

    /**
     * Canonical materials list. Reads `materials_used` only (no legacy
     * scalar fallback) and returns a predictable normalized shape with all
     * canonical keys present.
     *
     * @return array<int, array{part_no: ?string, manufacturing_no: ?string, description: ?string, qty: int}>
     */
    public function getMaterialsSummary(): array
    {
        return static::normalizeMaterials($this->materials_used);
    }

    /**
     * Normalize an arbitrary materials array into the canonical shape:
     * trimmed strings, empty strings as null, integer qty (min 1), only the
     * canonical keys, and empty rows dropped.
     *
     * @return array<int, array{part_no: ?string, manufacturing_no: ?string, description: ?string, qty: int}>
     */
    public static function normalizeMaterials(?array $materials): array
    {
        if (empty($materials)) {
            return [];
        }

        $normalized = [];

        foreach ($materials as $material) {
            if (! is_array($material)) {
                continue;
            }

            $partNo = self::cleanString($material['part_no'] ?? null);
            $manufacturingNo = self::cleanString($material['manufacturing_no'] ?? null);
            $description = self::cleanString($material['description'] ?? null);

            $qtyRaw = $material['qty'] ?? null;
            $qty = is_numeric($qtyRaw) ? max(1, (int) round((float) $qtyRaw)) : 1;

            // Skip completely empty rows
            if ($partNo === null && $manufacturingNo === null && $description === null) {
                continue;
            }

            $normalized[] = [
                'part_no' => $partNo,
                'manufacturing_no' => $manufacturingNo,
                'description' => $description,
                'qty' => $qty,
            ];
        }

        return $normalized;
    }

    private static function cleanString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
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
                if (! in_array($action, $actions)) {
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
        if (! empty($actions)) {
            $this->action = $actions[0];
        }
    }
}
