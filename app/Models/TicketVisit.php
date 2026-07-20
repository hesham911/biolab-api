<?php

namespace App\Models;

use App\Enum\SignatureRoleEnum;
use App\Enum\VisitSourceEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class TicketVisit extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = [
        'ticket_id',
        'visit_no',
        'engineer_id',
        'source',
        'scheduled_for',
        'started_at',
        'ended_at',
        'is_final',
        'is_transfer',
    ];

    protected $casts = [
        'source' => VisitSourceEnum::class,
        'scheduled_for' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'is_final' => 'boolean',
        'is_transfer' => 'boolean',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('signatures')
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/gif']);

        $this->addMediaCollection('report_pdf')
            ->useDisk('public')
            ->acceptsMimeTypes(['application/pdf']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(300)
            ->height(300)
            ->sharpen(10);
    }

    // Relationships
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class)->withTrashed();
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(Engineer::class)->withTrashed();
    }

    public function reportForm(): HasOne
    {
        return $this->hasOne(TicketReportForm::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(TicketReportSignature::class);
    }

    // Helper methods
    public function getEngineerSignature(): ?TicketReportSignature
    {
        return $this->signatures()->where('signed_by_role', SignatureRoleEnum::ENGINEER)->first();
    }

    public function getInstrumentUserSignature(): ?TicketReportSignature
    {
        // Get customer signature (only one signature exists per role due to business logic)
        // Can be from client_app (customer signed) or engineer_app (engineer signed on behalf of customer)
        return $this->signatures()
            ->where('signed_by_role', SignatureRoleEnum::CUSTOMER)
            ->first();
    }

    public function hasSignatureFor(SignatureRoleEnum $role): bool
    {
        return $this->signatures()->where('signed_by_role', $role)->exists();
    }

    /**
     * A visit is fully signed only when both required roles are on record.
     *
     * Each role is verified independently rather than counting rows, so
     * duplicate or malformed data can never satisfy the rule.
     */
    public function hasAllSignatures(): bool
    {
        return $this->hasSignatureFor(SignatureRoleEnum::ENGINEER)
            && $this->hasSignatureFor(SignatureRoleEnum::CUSTOMER);
    }

    /**
     * The signature roles still missing from this visit, in report order.
     *
     * @return array<int, SignatureRoleEnum>
     */
    public function getPendingSignatureRoles(): array
    {
        return array_values(array_filter(
            [SignatureRoleEnum::ENGINEER, SignatureRoleEnum::CUSTOMER],
            fn (SignatureRoleEnum $role): bool => ! $this->hasSignatureFor($role)
        ));
    }

    /**
     * A deterministic SHA-256 fingerprint of the data that drives the rendered
     * report, computed from fresh committed values.
     *
     * Unlike a timestamp comparison (which can collide at second precision), the
     * fingerprint changes exactly when the rendered content should: a signature
     * is added or replaced, the report form is edited, or the report template is
     * switched. The normalized payload (fixed key order) is:
     *
     *  - report_form_id / report_form_updated_at
     *  - engineer_signature_id / engineer_signature_signed_at (when present)
     *  - customer_signature_id / customer_signature_signed_at (when present)
     *  - template (the configured report Blade view)
     */
    public function reportFingerprint(): string
    {
        $reportForm = $this->reportForm;
        $engineerSignature = $this->getEngineerSignature();
        $customerSignature = $this->getInstrumentUserSignature();

        $payload = [
            'report_form_id' => $reportForm?->id,
            'report_form_updated_at' => optional($reportForm?->updated_at)->toIso8601String(),
            'engineer_signature_id' => $engineerSignature?->id,
            'engineer_signature_signed_at' => optional($engineerSignature?->signed_at)->toIso8601String(),
            'customer_signature_id' => $customerSignature?->id,
            'customer_signature_signed_at' => optional($customerSignature?->signed_at)->toIso8601String(),
            'template' => config('reports.ticket_template', 'reports.ticket-report'),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Whether the stored report PDF is out of date with respect to the current
     * committed report data, decided by a deterministic content fingerprint
     * rather than timestamps (which can collide at second precision).
     *
     *  - No stored PDF                              → stale.
     *  - Stored PDF without a report_fingerprint    → stale (legacy: regenerate
     *    once, then it carries a fingerprint and becomes current).
     *  - Stored fingerprint != current fingerprint  → stale.
     *  - Fingerprints match                         → current.
     *
     * No cache and no extra schema: the fingerprint lives in the media row's
     * custom properties. This is the durable signal that a post-commit
     * regeneration is still required after an earlier failure.
     */
    public function reportPdfIsStale(): bool
    {
        $pdf = $this->getFirstMedia('report_pdf');

        if (! $pdf) {
            return true;
        }

        $storedFingerprint = $pdf->getCustomProperty('report_fingerprint');

        if (! is_string($storedFingerprint) || $storedFingerprint === '') {
            return true;
        }

        return ! hash_equals($storedFingerprint, $this->reportFingerprint());
    }

    public function getDurationInMinutes(): ?int
    {
        if ($this->started_at && $this->ended_at) {
            return $this->started_at->diffInMinutes($this->ended_at);
        }

        return null;
    }

    public function isCompleted(): bool
    {
        return $this->ended_at !== null && $this->hasAllSignatures();
    }
}
