<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use App\Trait\HasLoginMeta;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Engineer extends Authenticatable implements HasMedia
{
    use HasApiTokens, Notifiable, SoftDeletes, HasActiveFlag, HasPhones, InteractsWithMedia, HasLoginMeta;

    protected $fillable=[
        'name',
        'email',
        'password',
        'type',
        'email_verified_at',
        'is_active',
    ];

    protected $hidden = ['password','remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class,'branch_customer');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 300, 300)
            ->format('webp');

        $this->addMediaConversion('square-center')
            ->crop(400, 400, CropPosition::Center);
    }
}
