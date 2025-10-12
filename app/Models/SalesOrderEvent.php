<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderEvent extends Model
{
    protected $fillable = [
        'sales_order_id','from_status','to_status','actor_type','actor_id','note','occurred_at'
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    public function order(): BelongsTo { return $this->belongsTo(SalesOrder::class, 'sales_order_id'); }
}


