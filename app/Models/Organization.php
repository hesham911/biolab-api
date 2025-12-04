<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Organization extends Model implements HasMedia
{
    use HasActiveFlag, InteractsWithMedia, SoftDeletes;

    protected $fillable = ['name_en', 'name_ar', 'type_id', 'role', 'is_active', 'legacy_cstm_id', 'website'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public $appends = [
        'organization_type',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(OrganizationType::class, 'type_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'organization_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'organization_id');
    }

    public function social(): MorphMany
    {
        return $this->morphMany(Social::class, 'socialable')->orderByDesc('is_primary')->orderBy('id');
    }

    public function productSerials(): HasMany
    {
        return $this->hasMany(ProductSerial::class, 'organization_id');
    }

    public function scopeVendors($q)
    {
        return $q->whereIn('role', ['vendor', 'both']);
    }

    public function scopeClients($q)
    {
        return $q->whereIn('role', ['client', 'both']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 300, 300)
            ->format('webp');

        $this->addMediaConversion('square-center')
            ->crop(400, 400, CropPosition::Center);
    }

    public function getOrganizationTypeAttribute()
    {
        $locale = app()->getLocale();
        if (str_starts_with($locale, 'ar')) {
            return $this->type?->name_ar;
        } elseif (str_starts_with($locale, 'en')) {
            return $this->type?->name_en;
        } else {
            return null;
        }

    }
}
