<?php

namespace App\Services\V1\Push;

use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\ApnsConfig;

class FcmService
{
    protected Messaging $messaging;

    public function __construct()
    {
        try {
            $this->messaging = app(Messaging::class);
        } catch (\Exception $e) {
            Log::error('FCM initialization failed', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Send FCM notification to multiple tokens
     *
     * @param array $tokens FCM device tokens
     * @param string $title Notification title
     * @param string $body Notification body
     * @param array $data Additional data payload
     * @param bool $withSound Enable notification sound
     * @return array Results with success/failed tokens
     */
    public function sendToTokens(
        array $tokens,
        string $title,
        string $body,
        array $data = [],
        bool $withSound = true
    ): array {
        if (empty($tokens)) {
            return ['success' => [], 'failed' => []];
        }

        $notification = FcmNotification::create($title, $body);

        // Android configuration with sound
        // Note: "priority" is valid on AndroidConfig level, but NOT inside "notification"
        // to avoid "Unknown name \"priority\" at 'message.android.notification'" errors from FCM.
        $androidConfig = [
            'priority' => 'high',
            'notification' => [
                'sound' => $withSound ? 'default' : null,
                'channel_id' => 'biolab_notifications',
            ],
        ];

        // iOS/APNS configuration with sound
        $apnsConfig = [
            'headers' => [
                'apns-priority' => '10',
            ],
            'payload' => [
                'aps' => [
                    'sound' => $withSound ? 'default' : null,
                    'badge' => 1,
                    'content-available' => 1,
                ],
            ],
        ];

        $success = [];
        $failed = [];

        foreach ($tokens as $token) {
            try {
                $message = CloudMessage::withTarget('token', $token)
                    ->withNotification($notification)
                    ->withData($data)
                    ->withAndroidConfig($androidConfig)
                    ->withApnsConfig($apnsConfig);

                $this->messaging->send($message);
                $success[] = $token;

                Log::info('FCM notification sent successfully', [
                    'token' => substr($token, 0, 20) . '...',
                    'title' => $title,
                ]);
            } catch (\Exception $e) {
                $failed[] = $token;
                Log::error('Failed to send FCM notification', [
                    'token' => substr($token, 0, 20) . '...',
                    'error' => $e->getMessage(),
                    'title' => $title,
                ]);
            }
        }

        return [
            'success' => $success,
            'failed' => $failed,
        ];
    }

    /**
     * Send FCM notification to a single token
     */
    public function sendToToken(
        string $token,
        string $title,
        string $body,
        array $data = [],
        bool $withSound = true
    ): bool {
        $result = $this->sendToTokens([$token], $title, $body, $data, $withSound);
        return !empty($result['success']);
    }

    /**
     * Send to topic
     */
    public function sendToTopic(
        string $topic,
        string $title,
        string $body,
        array $data = [],
        bool $withSound = true
    ): bool {
        try {
            $notification = FcmNotification::create($title, $body);

            $androidConfig = [
                'priority' => 'high',
                'notification' => [
                    'sound' => $withSound ? 'default' : null,
                    'channel_id' => 'biolab_notifications',
                ],
            ];

            $apnsConfig = [
                'payload' => [
                    'aps' => [
                        'sound' => $withSound ? 'default' : null,
                        'badge' => 1,
                    ],
                ],
            ];

            $message = CloudMessage::withTarget('topic', $topic)
                ->withNotification($notification)
                ->withData($data)
                ->withAndroidConfig($androidConfig)
                ->withApnsConfig($apnsConfig);

            $this->messaging->send($message);

            Log::info('FCM topic notification sent', ['topic' => $topic, 'title' => $title]);
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send FCM topic notification', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
