<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Nnjeim\World\Models\City;
use Nnjeim\World\Models\Country;
use Nnjeim\World\Models\State;

class OrganizationBranch extends Model
{
    use HasActiveFlag;

    protected $fillable=['name_en','name_ar','address_ar','address_en','organization_id','latitude','longitude','country_id','state_id','city_id','is_active'];

    protected $casts=[
        'is_active' => 'boolean'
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

    public function organizations(): BelongsTo
    {
        return $this->belongsTo(Organization::class,'organization_id');
    }
}
