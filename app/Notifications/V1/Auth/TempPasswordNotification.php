<?php

namespace App\Notifications\V1\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class TempPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $plainPassword,
        public ?string $subject = null,
        public ?string $bladeView = null,
        public array $extra = []
    ) {}



    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        // قيم افتراضية ذكية
        $displayName = method_exists($notifiable, 'loginDisplayName')
            ? $notifiable->loginDisplayName()
            : ($notifiable->name ?? $notifiable->email);

        $loginUrl = method_exists($notifiable, 'loginUrl')
            ? $notifiable->loginUrl()
            : config('app.url');

        $roleLabel = method_exists($notifiable, 'roleLabel')
            ? $notifiable->roleLabel()
            : __('users.labels.user');

        $subject = $this->subject
            ?? __('auth.temp_password.subject', ['role' => $roleLabel])
            ?? 'تفاصيل حسابك المؤقتة';

        if ($this->bladeView) {
            return (new MailMessage)
                ->subject($subject)
                ->view($this->bladeView, array_merge([
                    'displayName' => $displayName,
                    'loginUrl'    => $loginUrl,
                    'password'    => $this->plainPassword,
                    'roleLabel'   => $roleLabel,
                    'notifiable'  => $notifiable,
                ], $this->extra));
        }

        return (new MailMessage)
            ->subject($subject)
            ->greeting("مرحبًا {$displayName}")
            ->line("تم إنشاء حساب {$roleLabel} لك بنجاح.")
            ->line("كلمة المرور المؤقتة: **{$this->plainPassword}**")
            ->action('تسجيل الدخول', $loginUrl)
            ->line('يُفضّل تغيير كلمة المرور بعد أول تسجيل دخول.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
