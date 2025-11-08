<?php

namespace App\Notifications\Channels;

use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class WhatsAppChannel
{
    protected WhatsappSender $whatsappSender;

    public function __construct(WhatsappSender $whatsappSender)
    {
        $this->whatsappSender = $whatsappSender;
    }

    /**
     * Send the given notification via WhatsApp.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        // Get phone number in E.164 format
        $phoneNumber = $this->getPhoneNumber($notifiable);

        if (!$phoneNumber) {
            Log::info('No WhatsApp phone number found for notifiable', [
                'notifiable_type' => get_class($notifiable),
                'notifiable_id' => $notifiable->id ?? null,
            ]);
            return;
        }

        // Get WhatsApp message from notification
        if (!method_exists($notification, 'toWhatsApp')) {
            Log::warning('Notification does not have toWhatsApp method', [
                'notification' => get_class($notification),
            ]);
            return;
        }

        $message = $notification->toWhatsApp($notifiable);

        if (!$message || empty($message)) {
            Log::warning('Empty WhatsApp message from notification', [
                'notification' => get_class($notification),
            ]);
            return;
        }

        try {
            $this->whatsappSender->sendPlain($phoneNumber, $message);
            
            Log::info('WhatsApp notification sent', [
                'notifiable_type' => get_class($notifiable),
                'notifiable_id' => $notifiable->id ?? null,
                'phone' => substr($phoneNumber, 0, 8) . '...',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send WhatsApp notification', [
                'notifiable_type' => get_class($notifiable),
                'notifiable_id' => $notifiable->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Get the phone number from notifiable in E.164 format
     */
    protected function getPhoneNumber(object $notifiable): ?string
    {
        // Try to get primary WhatsApp phone
        if (method_exists($notifiable, 'phones')) {
            $whatsappPhone = $notifiable->phones()
                ->where('type', 'whatsapp')
                ->where('is_verified', true)
                ->first();

            if ($whatsappPhone && $whatsappPhone->e164) {
                return $whatsappPhone->e164;
            }

            // Fallback to primary mobile phone
            $mobilePhone = $notifiable->phones()
                ->where('type', 'mobile')
                ->where('is_primary', true)
                ->first();

            if ($mobilePhone && $mobilePhone->e164) {
                return $mobilePhone->e164;
            }

            // Fallback to any phone with e164
            $anyPhone = $notifiable->phones()
                ->whereNotNull('e164')
                ->first();

            if ($anyPhone && $anyPhone->e164) {
                return $anyPhone->e164;
            }
        }

        return null;
    }
}
