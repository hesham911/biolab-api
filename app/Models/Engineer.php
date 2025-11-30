<?php

namespace App\Models;

use App\Trait\BelongsToBranches;
use App\Trait\HasActiveFlag;
use App\Trait\HasDeviceTokens;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Engineer extends Model implements HasMedia
{
    use BelongsToBranches, HasActiveFlag, HasDeviceTokens, HasFactory, HasPhones, InteractsWithMedia, Notifiable, SoftDeletes;

    protected $fillable = [
        'is_active',
        'current_branch_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 300, 300)
            ->format('webp');

        $this->addMediaConversion('square-center')
            ->crop(400, 400, CropPosition::Center);
    }

    public function employee()
    {
        return $this->morphOne(Employee::class, 'employable');
    }

    public function assignedTickets()
    {
        return $this->hasMany(Ticket::class, 'assigned_engineer_id');
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class, 'assigned_engineer_id');
    }

    public function visits()
    {
        return $this->hasMany(TicketVisit::class);
    }

    public function currentBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'current_branch_id');
    }
}
