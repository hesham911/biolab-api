<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSerial extends Model
{
    use HasActiveFlag;

    protected $fillable=[
        'product_id',
        'serial_number',
        'status',
        'is_blocked',
        'warranty_start_at',
        'warranty_end_at',
    ];

    protected $casts=[
        'warranty_start_at' => 'datetime',
        'warranty_end_at'   => 'datetime',
        'created_at'        => 'datetime',
        'updated_at'        => 'datetime',
        'deleted_at'        => 'datetime',
        'is_blocked'        => 'boolean',
    ];
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
