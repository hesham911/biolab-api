<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrganizationType extends Model
{
    use HasActiveFlag, SoftDeletes;

    protected $fillable = ['name_en', 'name_ar', 'code', 'role_scope', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'name',
    ];

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function scopeForRole($q, string $role)
    {
        return $q->where('role_scope', $role);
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
