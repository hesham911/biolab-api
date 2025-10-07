<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketClientRequestDetails extends Model
{
    protected $fillable = [
        'ticket_id',
        'alarm_code',
        'alarm_message',
        'order_type',
    ];

    protected $casts = [
        'order_type' => 'string',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}