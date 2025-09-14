<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSerial extends Model
{
    protected $fillable=[
        'product_id',
        'serial_number',
        'serial_number',
        'status',
        'warranty_start_at',
        'warranty_end_at',
    ];

    protected $casts=[
        'warranty_start_at' => 'datetime',
        'warranty_end_at'   => 'datetime',
        'created_at'        => 'datetime',
        'updated_at'        => 'datetime',
        'deleted_at'        => 'datetime',
    ];
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
