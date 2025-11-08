<?php

namespace App\Notifications;

use App\Events\NotificationSent;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class TestNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $data = [
            'type' => 'test',
            'entity' => 'test',
            'entity_id' => 0,
            'title' => 'Test Notification - ' . now()->format('H:i:s'),
            'body' => 'This is a test notification sent at ' . now()->toDateTimeString(),
            'route' => '/dashboard',
            'event_type' => 'test',
        ];

        // Broadcast in real-time for dashboard users (User model only)
        if (get_class($notifiable) === \App\Models\User::class && method_exists($notifiable, 'getKey')) {
            \Illuminate\Support\Facades\Log::info('Broadcasting notification to Pusher', [
                'user_id' => $notifiable->getKey(),
                'data' => $data
            ]);
            try {
                event(new NotificationSent((int) $notifiable->getKey(), $data));
            }catch (\Exception $exception){
                Log::info('error from test notifications',['error' => $exception]);
            }

        }

        return $data;
    }
}


