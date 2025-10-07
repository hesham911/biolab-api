<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReceivedByOption extends Model
{
    protected $table = 'received_by_options';

    protected $fillable = [
        'label',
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
}