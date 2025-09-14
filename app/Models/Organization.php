<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Organization extends Model
{
    use  HasActiveFlag;
    protected $fillable=['name_en','name_ar','type_id','role','is_active'];

    protected $casts=[
        'is_active' => 'boolean'
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(OrganizationType::class,'type_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class,'organization_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class,'organization_id');
    }

    public function social(): MorphMany
    {
        return $this->morphMany(Social::class, 'socialable')->orderByDesc('is_primary')->orderBy('id');
    }

    public function scopeVendors($q){ return $q->whereIn('role', ['vendor','both']); }
    public function scopeClients($q){ return $q->whereIn('role', ['client','both']); }

}
