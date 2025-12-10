<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Nnjeim\World\Models\City;
use Nnjeim\World\Models\Country;
use Nnjeim\World\Models\State;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Branch extends Model implements HasMedia
{
    use HasActiveFlag, HasPhones, InteractsWithMedia, SoftDeletes;

    protected $fillable = ['name_en', 'name_ar', 'organization_id', 'biolab_branch_id', 'address_ar', 'address_en', 'latitude', 'longitude', 'is_active', 'state_id', 'city_id', 'country_id'];

    protected $appends =
        [
            'name',
            'city_name',
        ];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'branch_customer')
            ->withTimestamps()
            ->withPivot('assigned_by', 'assigned_at');
    }

    public function productSerials(): HasMany
    {
        return $this->hasMany(ProductSerial::class, 'organization_id');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 300, 300)
            ->format('webp');

        $this->addMediaConversion('square-center')
            ->crop(400, 400, CropPosition::Center);
    }

    public function engineers()
    {
        return $this->morphedByMany(Engineer::class, 'branchable', 'branchables')
            ->withTimestamps()->withPivot('assigned_by', 'assigned_at');
    }

    public function deliveries()
    {
        return $this->morphedByMany(Delivery::class, 'branchable', 'branchables')
            ->withTimestamps()->withPivot('assigned_by', 'assigned_at');
    }

    public function exhibitions()
    {
        return $this->morphedByMany(Exhibition::class, 'branchable', 'branchables')
            ->withTimestamps()->withPivot('assigned_by', 'assigned_at');
    }

    public function sellers()
    {
        return $this->morphedByMany(Seller::class, 'branchable', 'branchables')
            ->withTimestamps()->withPivot('assigned_by', 'assigned_at');
    }

    public function stockers()
    {
        return $this->morphedByMany(Stocker::class, 'branchable', 'branchables')
            ->withTimestamps()->withPivot('assigned_by', 'assigned_at');
    }

    public function scopeVendor($q)
    {
        return $q->whereHas('organization', fn ($qq) => $qq->vendors());
    }

    public function scopeClient($q)
    {
        return $q->whereHas('organization', fn ($qq) => $qq->clients());
    }

    public function assignedTickets()
    {
        return $this->hasMany(Ticket::class, 'assigned_branch_id');
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class, 'assigned_branch_id');
    }

    public function ticketTransfersFrom()
    {
        return $this->hasMany(TicketTransfer::class, 'from_branch_id');
    }

    public function ticketTransfersTo()
    {
        return $this->hasMany(TicketTransfer::class, 'to_branch_id');
    }

    public function biolabBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'biolab_branch_id');
    }

    public function linkedCustomerBranches(): HasMany
    {
        return $this->hasMany(Branch::class, 'biolab_branch_id');
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class, 'branch_id');
    }

    public function getNameAttribute($value)
    {
        $locale = app()->getLocale();
        if (str_starts_with($locale, 'ar')) {
            return $this->attributes['name_ar'] ?? $value ?? $this->attributes['name_en'] ?? '';
        }

        return $this->attributes['name_en'] ?? $value ?? $this->attributes['name_ar'] ?? '';
    }

    public function getCityNameAttribute()
    {
        return $this->city?->name ?? null;
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'branch_user')
            ->withTimestamps()
            ->withPivot('assigned_by', 'assigned_at');
    }
}
