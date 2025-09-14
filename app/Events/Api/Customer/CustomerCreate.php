<?php

namespace App\Events\Api\Customer;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Events\Dispatchable;
use App\Models\Customer;
use Illuminate\Queue\SerializesModels;

class CustomerCreate
{
    use   Dispatchable, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(
        public Customer $customer,
        public string $password
    )
    {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('channel-name'),
        ];
    }
}
