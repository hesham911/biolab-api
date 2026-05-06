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
        return $this->hasMany(TicketReportSignature::class)->withTrashed();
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

    public function hasAllSignatures(): bool
    {
        return $this->signatures()->count() >= 1;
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