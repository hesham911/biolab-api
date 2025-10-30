<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketAction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'ticket_id',
        'type',
        'reason',
        'created_by',
        'engineer_id',
        'created_at'
    ];

    protected $casts = [
        'created_at' => 'datetime'
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isReject(): bool
    {
        return $this->type === 'reject';
    }

    public function isTransfer(): bool
    {
        return $this->type === 'transfer';
    }
}
