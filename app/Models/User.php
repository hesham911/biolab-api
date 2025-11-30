<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Trait\BelongsToBranches;
use App\Trait\HasActiveFlag;
use App\Trait\HasDeviceTokens;
use App\Trait\HasLoginMeta;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasMedia
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, InteractsWithMedia, BelongsToBranches, HasActiveFlag, HasLoginMeta, HasDeviceTokens, HasPhones;

    protected string $guard_name = 'api';
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'type'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean'
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images')
            ->useDisk('storage')
            ->withResponsiveImages();
    }


    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb-webp')
            ->performOnCollections('images')
            ->fit(Fit::Crop, 300, 300)         // قص مركزي مع تحجيم
            ->format('webp')
            ->quality(82)
            ->queued();

        $this->addMediaConversion('thumb-jpg') // Fallback
        ->performOnCollections('images')
            ->fit(Fit::Crop, 300, 300)
            ->format('jpg')
            ->quality(85)
            ->queued();

        $this->addMediaConversion('square-400-webp')
            ->performOnCollections('images')
            ->fit(Fit::Crop, 400, 400)
            ->format('webp')
            ->quality(85)
            ->queued();

        $this->addMediaConversion('square-400-jpg') // Fallback
        ->performOnCollections('images')
            ->fit(Fit::Crop, 400, 400)
            ->format('jpg')
            ->quality(87)
            ->queued();
    }

    public function loginUrl(): string
    {
        return config('app.dashboard_url');
    }
}
