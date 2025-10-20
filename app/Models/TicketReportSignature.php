<?php

namespace App\Models;

use App\Enum\SignatureRoleEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class TicketReportSignature extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = [
        'ticket_visit_id',
        'signed_by_role',
        'name',
        'signed_at',
    ];

    protected $casts = [
        'signed_by_role' => SignatureRoleEnum::class,
        'signed_at' => 'datetime',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('signature')
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/gif']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(200)
            ->height(100)
            ->sharpen(10);
    }

    public function ticketVisit(): BelongsTo
    {
        return $this->belongsTo(TicketVisit::class);
    }

    public function getSignatureUrl(): ?string
    {
        $media = $this->getFirstMedia('signature');
        return $media ? $media->getUrl() : null;
    }
}