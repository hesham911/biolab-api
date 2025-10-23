<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketConversation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'ticket_id',
        'opened_by_type',
        'opened_by_id',
        'reason',
        'created_at',
        'closed_at'
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'closed_at' => 'datetime'
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function openedBy()
    {
        return $this->morphTo();
    }

    public function messages()
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function close(): void
    {
        $this->update(['closed_at' => now()]);
    }
}
