<?php

// app/Models/Phone.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Phone extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'number','country_code','e164','type','is_primary','is_verified','verified_at','meta'
    ];

    protected $casts = [
        'is_primary'  => 'boolean',
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
        'meta'        => 'array',
    ];

    public function phoneable(): MorphTo
    {
        return $this->morphTo();
    }

    /* سكوبات سريعة */
    public function scopePrimary($q){ return $q->where('is_primary', true); }
    public function scopeVerified($q){ return $q->where('is_verified', true); }
}
