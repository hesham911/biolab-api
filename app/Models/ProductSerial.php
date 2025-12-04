<?php

namespace App\Models;

use App\Trait\HasActiveFlag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductSerial extends Model
{
    use HasActiveFlag, SoftDeletes;

    protected $fillable = [
        'product_id',
        'organization_id',
        'branch_id',
        'serial_number',
        'status',
        'is_blocked',
        'warranty_start_at',
        'warranty_end_at',
        'operating_date',
    ];

    protected $casts = [
        'warranty_start_at' => 'datetime',
        'warranty_end_at' => 'datetime',
        'operating_date' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'is_blocked' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function equipmentHistory()
    {
        return $this->hasOne(EquipmentHistoryCache::class);
    }
}
