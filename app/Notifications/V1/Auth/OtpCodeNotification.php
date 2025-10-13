<?php

namespace App\Notifications\V1\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class OtpCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $code,
        public string $purpose,
        public int $ttlMinutes = 10
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $title = match($this->purpose) {
            'forgot_password' => __('Reset Password Code'),
            'change_password' => __('Change Password Code'),
            default => __('One-Time Code'),
        };

        return (new MailMessage)
            ->subject($title)
            ->line(__('Your one-time code is: :code', ['code' => $this->code]))
            ->line(__('It will expire in :m minutes.', ['m' => $this->ttlMinutes]));
    }
}
