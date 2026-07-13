<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Product extends Model implements HasMedia
{
    use HasActiveFlag, InteractsWithMedia;

    protected $fillable = ['name_en', 'name_ar', 'model', 'description_en', 'description_ar', 'price', 'is_active', 'manufacturer_id'];

    protected $casts = [
        'is_active' => 'boolean',
        'price' => 'decimal:3',
    ];

    protected $appends = [
        'name',
    ];

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 300, 300)
            ->format('webp');

        $this->addMediaConversion('square-center')
            ->crop(400, 400, CropPosition::Center);
    }

    public function getNameAttribute($value)
    {
        $locale = app()->getLocale();
        if (str_starts_with($locale, 'ar')) {
            return $this->attributes['name_ar'] ?? $value ?? $this->attributes['name_en'] ?? '';
        }

        return $this->attributes['name_en'] ?? $value ?? $this->attributes['name_ar'] ?? '';
    }
}
