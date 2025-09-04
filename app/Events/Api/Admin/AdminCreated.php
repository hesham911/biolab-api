<?php

namespace App\Events\Api\Admin;

use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminCreated
{
    use   Dispatchable, SerializesModels;

    public bool $afterCommit = true;
    public function __construct(
        public User $admin,      // غيّر النوع لـ App\Models\Admin لو موجود
        public string $password
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin-created'),
        ];
    }
}
