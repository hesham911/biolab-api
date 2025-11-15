<?php

namespace App\Listeners;

use App\Events\TicketCompleted;
use App\Models\EquipmentHistoryCache;
use Illuminate\Queue\InteractsWithQueue;

class UpdateEquipmentHistoryCache
{
    use InteractsWithQueue;

    /**
     * Handle the event.
     */
    public function handle(TicketCompleted $event): void
    {
        $ticket = $event->ticket;

        if ($ticket->product_serial_id) {
            $history = EquipmentHistoryCache::firstOrCreate([
                'product_serial_id' => $ticket->product_serial_id,
            ]);

            $history->updateMetrics();
        }
    }
}