<?php

namespace App\Notifications\V1\Serials;

use App\Models\ProductSerial;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WarrantyExpiryReminderNotification extends Notification
{
    public function __construct(
        public ProductSerial $serial,
        public int $daysRemaining
    ) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (! empty($this->routeNotificationForMail($notifiable))) {
            $channels[] = 'mail';
        }

        if (method_exists($notifiable, 'hasActiveDeviceTokens') && $notifiable->hasActiveDeviceTokens()) {
            $channels[] = FcmChannel::class;
        }

        if ($this->hasWhatsAppPhone($notifiable)) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->getNotificationData();
        $serialUrl = config('app.dashboard_url')."/serials/{$this->serial->id}";

        return (new MailMessage)
            ->subject($data['title'])
            ->view('emails.notifications.warranty-expiry', [
                'title' => $data['title'],
                'body' => $data['body'],
                'serial' => $this->serial,
                'daysRemaining' => $this->daysRemaining,
                'actionUrl' => $serialUrl,
                'notifiable' => $notifiable,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $data = $this->getNotificationData();

        return [
            'type' => 'warranty',
            'entity' => 'product_serial',
            'entity_id' => $this->serial->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'route' => $data['route'],
            'days_remaining' => $this->daysRemaining,
        ];
    }

    public function toFcm(object $notifiable): array
    {
        $data = $this->getNotificationData();

        return [
            'title' => $data['title'],
            'body' => $data['body'],
            'sound' => true,
            'data' => [
                'type' => 'warranty',
                'entity' => 'product_serial',
                'entity_id' => (string) $this->serial->id,
                'route' => $data['route'],
            ],
        ];
    }

    public function toWhatsApp(object $notifiable): string
    {
        $data = $this->getNotificationData();

        return "*{$data['title']}*\n\n{$data['body']}\n\nرقم السيريال: {$this->serialLabel()}";
    }

    /**
     * Units may legitimately have no printed serial number; a customer-facing
     * message must never render a blank one.
     */
    protected function serialLabel(): string
    {
        return $this->serial->display_label;
    }

    protected function getNotificationData(): array
    {
        $productName = $this->serial->product?->name ?? 'الجهاز';
        $expiryDate = $this->serial->warranty_end_at?->format('Y-m-d');

        return match ($this->daysRemaining) {
            1 => [
                'title' => 'ضمان الجهاز ينتهي غداً',
                'body' => "ضمان {$productName} (س/ن: {$this->serialLabel()}) سينتهي غداً {$expiryDate}. تواصل معنا لتجديد الضمان.",
                'route' => "/serials/{$this->serial->id}",
            ],
            default => [
                'title' => "ضمان الجهاز ينتهي خلال {$this->daysRemaining} يوم",
                'body' => "ضمان {$productName} (س/ن: {$this->serialLabel()}) سينتهي بتاريخ {$expiryDate}. تواصل معنا لتجديد الضمان.",
                'route' => "/serials/{$this->serial->id}",
            ],
        };
    }

    protected function routeNotificationForMail(object $notifiable): ?string
    {
        if (method_exists($notifiable, 'routeNotificationForMail')) {
            return $notifiable->routeNotificationForMail();
        }

        return $notifiable->email ?? null;
    }

    protected function hasWhatsAppPhone(object $notifiable): bool
    {
        if (! method_exists($notifiable, 'phones')) {
            return false;
        }

        return $notifiable->phones()
            ->whereNotNull('e164')
            ->exists();
    }
}
