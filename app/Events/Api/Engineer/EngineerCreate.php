<?php

namespace App\Events\Api\Engineer;

use App\Models\Engineer;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EngineerCreate
{
    use   Dispatchable, SerializesModels;

    public bool $afterCommit = true;

    public function __construct(
        public Engineer $engineer,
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
