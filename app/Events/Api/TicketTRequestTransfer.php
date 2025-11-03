<?php

namespace App\Events\Api;

use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Ticket;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketTRequestTransfer
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Ticket $ticket,
        public Engineer $engineer,
        public Customer $customer,
    ) {

    }
}