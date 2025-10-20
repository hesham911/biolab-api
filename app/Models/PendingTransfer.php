<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendingTransfer extends Model
{
    protected $fillable = [
        'ticket_id',
        'from_engineer_id',
        'to_engineer_id',
        'reason',
        'status',
        'requested_by_user_id',
        'reviewed_by_user_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function fromEngineer(): BelongsTo
    {
        return $this->belongsTo(Engineer::class, 'from_engineer_id');
    }

    public function toEngineer(): BelongsTo
    {
        return $this->belongsTo(Engineer::class, 'to_engineer_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }
}

