<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\TestNotification;
use Illuminate\Console\Command;

class SendTestNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notify:test {userId? : User ID to notify}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a test database (and realtime) notification to a user';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $userId = $this->argument('userId');

        $user = null;
        if ($userId) {
            $user = User::find($userId);
            if (!$user) {
                $this->error("User with ID {$userId} not found.");
                return self::FAILURE;
            }
        } else {
            $user = User::first();
        }

        if (!$user) {
            $this->error('No users found in the database.');
            return self::FAILURE;
        }

        $user->notify(new TestNotification());
        $this->info('Test notification sent to user ID: '.$user->id);

        return self::SUCCESS;
    }
}


