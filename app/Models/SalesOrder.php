<?php

namespace App\Models;

use App\Enum\SalesOrderStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'source',
        'type',
        'customer_id',
        'branch_id',
        'seller_id',
        'exhibition_id',
        'stocker_id',
        'delivery_id',
        'status',
        'priority',
        'notes',
        'hold_reason',
        'cancel_reason',
        'requested_at',
        'exhibition_assigned_at',
        'store_assigned_at',
        'delivery_assigned_at',
        'out_for_delivery_at',
        'delivered_at',
        'created_by_id',
        'updated_by_id',
    ];

    protected $casts = [
        'status' => SalesOrderStatusEnum::class,
        'requested_at' => 'datetime',
        'exhibition_assigned_at' => 'datetime',
        'store_assigned_at' => 'datetime',
        'delivery_assigned_at' => 'datetime',
        'out_for_delivery_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    // Relations
    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SalesOrderEvent::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class);
    }

    public function stocker(): BelongsTo
    {
        return $this->belongsTo(Stocker::class);
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    public function scopeFilter($query, array $filters)
    {
        return $query
            ->when($filters['status'] ?? null, function ($query, $status) {
                $query->where('status', $status);
            })
            ->when($filters['type'] ?? null, function ($query, $type) {
                $query->where('type', $type);
            })
            ->when($filters['date_from'] ?? null, function ($query, $date) {
                $query->whereDate('created_at', '>=', $date);
            })
            ->when($filters['priority'] ?? null, function ($query, $priority) {
                $query->where('priority', $priority);
            })
            ->when($filters['source'] ?? null, function ($query, $source) {
                $query->where('source', $source);
            })
            ->when($filters['date_to'] ?? null, function ($query, $date) {
                $query->whereDate('created_at', '<=', $date);
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where('note', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('hold_reason', 'like', "%{$search}%")
                    ->orWhere('cancel_reason', 'like', "%{$search}%");
            });
    }
}
