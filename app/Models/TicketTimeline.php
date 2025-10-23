<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketTimeline extends Model
{
    protected $table = 'ticket_timeline'; // Specify singular table name
    
    public $timestamps = false;

    protected $fillable = [
        'ticket_id',
        'status_from',
        'status_to',
        'action_by_type',
        'action_by_id',
        'notes',
        'created_at'
    ];

    protected $casts = [
        'created_at' => 'datetime'
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function actionBy()
    {
        return $this->morphTo();
    }
}
