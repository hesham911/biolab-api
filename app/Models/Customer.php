<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use App\Trait\HasDeviceTokens;
use App\Trait\HasPhones;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes, HasActiveFlag, HasPhones, Notifiable, HasDeviceTokens;

    public $role_label = 'عميل';

    protected $fillable = [
        'organization_id',
        'is_active',
        'legacy_cstm_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public $appends =[
        'organization_name'
    ];

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class,'branch_customer');
    }

    public function loginUrl(): string
    {
        return config('app.customer_mobile');
    }

    public function employee(): MorphOne
    {
        return $this->morphOne(Employee::class, 'employable');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class,'organization_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function productSerials(): HasMany
    {
        return $this->hasMany(ProductSerial::class, 'organization_id');
    }

    public function getOrganizationNameAttribute()
    {
        $locale = app()->getLocale();
        if (str_starts_with($locale, 'ar')) {
            return $this->organization?->name_ar;
        }elseif (str_starts_with($locale, 'en')){
            return $this->organization?->name_en;
        }else{
            return null;
        }
    }

}
