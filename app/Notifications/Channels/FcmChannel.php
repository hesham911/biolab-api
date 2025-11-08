<?php

namespace App\Notifications\Channels;

use App\Services\V1\Push\FcmService;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class FcmChannel
{
    protected FcmService $fcmService;

    public function __construct(FcmService $fcmService)
    {
        $this->fcmService = $fcmService;
    }

    /**
     * Send the given notification.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        // Check if notifiable has getFcmTokens method
        if (!method_exists($notifiable, 'getFcmTokens')) {
            Log::warning('Notifiable does not have getFcmTokens method', [
                'notifiable' => get_class($notifiable),
            ]);
            return;
        }

        $tokens = $notifiable->getFcmTokens();

        if (empty($tokens)) {
            Log::info('No FCM tokens found for notifiable', [
                'notifiable_type' => get_class($notifiable),
                'notifiable_id' => $notifiable->id ?? null,
            ]);
            return;
        }

        // Get FCM message from notification
        if (!method_exists($notification, 'toFcm')) {
            Log::warning('Notification does not have toFcm method', [
                'notification' => get_class($notification),
            ]);
            return;
        }

        $fcmData = $notification->toFcm($notifiable);

        if (!$fcmData || !isset($fcmData['title']) || !isset($fcmData['body'])) {
            Log::warning('Invalid FCM data from notification', [
                'notification' => get_class($notification),
                'data' => $fcmData,
            ]);
            return;
        }

        $title = $fcmData['title'];
        $body = $fcmData['body'];
        $data = $fcmData['data'] ?? [];
        $withSound = $fcmData['sound'] ?? true;

        // Send to all tokens
        $this->fcmService->sendToTokens($tokens, $title, $body, $data, $withSound);
    }
}
