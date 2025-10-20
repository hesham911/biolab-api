<?php

namespace App\Models;

use App\Enum\TicketStatusEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EquipmentHistoryCache extends Model
{
    protected $table = 'equipment_history_cache';
    protected $fillable = [
        'product_serial_id',
        'last_ticket_id',
        'last_status',
        'last_completed_at',
        'total_visits',
        'mttr_minutes',
        'mtbf_days',
    ];

    protected $casts = [
        'last_status' => TicketStatusEnum::class,
        'last_completed_at' => 'datetime',
    ];

    public function productSerial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class);
    }

    public function lastTicket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'last_ticket_id');
    }

    // Helper methods
    public function getMttrInHours(): ?float
    {
        return $this->mttr_minutes ? round($this->mttr_minutes / 60, 2) : null;
    }

    public function getMtbfInDays(): ?int
    {
        return $this->mtbf_days;
    }

    public function updateMetrics(): void
    {
        $tickets = Ticket::where('product_serial_id', $this->product_serial_id)
            ->where('status', TicketStatusEnum::COMPLETED)
            ->orderBy('completed_at')
            ->get();

        if ($tickets->isEmpty()) {
            return;
        }

        $this->total_visits = $tickets->sum(function ($ticket) {
            return $ticket->visits()->count();
        });

        // Calculate MTTR (Mean Time To Repair)
        $totalRepairTime = 0;
        $completedTickets = 0;

        foreach ($tickets as $ticket) {
            if ($ticket->requested_at && $ticket->completed_at) {
                $totalRepairTime += $ticket->requested_at->diffInMinutes($ticket->completed_at);
                $completedTickets++;
            }
        }

        $this->mttr_minutes = $completedTickets > 0 ? round($totalRepairTime / $completedTickets) : null;

        // Calculate MTBF (Mean Time Between Failures)
        if ($tickets->count() > 1) {
            $firstTicket = $tickets->first();
            $lastTicket = $tickets->last();
            
            if ($firstTicket->completed_at && $lastTicket->completed_at) {
                $totalTime = $firstTicket->completed_at->diffInDays($lastTicket->completed_at);
                $this->mtbf_days = round($totalTime / ($tickets->count() - 1));
            }
        }

        $this->last_ticket_id = $tickets->last()->id;
        $this->last_status = $tickets->last()->status;
        $this->last_completed_at = $tickets->last()->completed_at;
        
        $this->save();
    }
}