<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Sort fields the dashboard `/products` index accepts. Anything else is
     * coerced to the default, so this list is also the whitelist.
     *
     * @var list<string>
     */
    public const DASHBOARD_SORT_FIELDS = ['id', 'name_en', 'name_ar', 'model', 'created_at', 'updated_at'];

    public const DASHBOARD_DEFAULT_SORT = 'id';

    public const DASHBOARD_DEFAULT_DIRECTION = 'desc';

    /**
     * The ordering behind the dashboard `/products` page, so row position 1..N
     * means the same thing to the controller and to any tooling that has to
     * reason about what an operator actually sees.
     *
     * An unrecognised field or direction falls back to the default rather than
     * reaching the database, which is what makes the sort parameters safe to
     * accept from a request.
     */
    public function scopeDashboardOrdered(Builder $query, ?string $sortBy = null, ?string $sortDirection = null): Builder
    {
        $sortBy = in_array($sortBy, self::DASHBOARD_SORT_FIELDS, true)
            ? $sortBy
            : self::DASHBOARD_DEFAULT_SORT;

        $sortDirection = in_array(strtolower((string) $sortDirection), ['asc', 'desc'], true)
            ? strtolower((string) $sortDirection)
            : self::DASHBOARD_DEFAULT_DIRECTION;

        return $query->orderBy($sortBy, $sortDirection);
    }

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
