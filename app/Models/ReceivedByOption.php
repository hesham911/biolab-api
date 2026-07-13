<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReceivedByOption extends Model
{
    use SoftDeletes;

    protected $table = 'received_by_options';

    protected $fillable = [
        'label',
        'code',
        'options',
        'options_en',
        'options_ar',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    /**
     * Locale-aware label accessor. If translation columns exist, prefer them.
     */
    public function getOptionsAttribute($value): string
    {
        $locale = app()->getLocale();
        if (str_starts_with($locale, 'ar')) {
            return $this->attributes['options_ar'] ?? $value ?? $this->attributes['options_en'] ?? '';
        }

        return $this->attributes['options_en'] ?? $value ?? $this->attributes['options_ar'] ?? '';
    }
}
