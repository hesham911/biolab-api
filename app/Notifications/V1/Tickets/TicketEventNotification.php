<?php

namespace App\Notifications\V1\Tickets;

use App\Events\NotificationSent;
use App\Models\Ticket;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketEventNotification extends Notification
{
    // use Queueable; // معطل للإرسال المباشر

    public function __construct(
        public Ticket $ticket,
        public string $eventType,
        public array $extraData = []
    ) {}

    /**
     * Get the notification's delivery channels.
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        // Add mail if notifiable has email
        if ($this->hasEmail($notifiable)) {
            $channels[] = 'mail';
        }

        // Add FCM if has device tokens
        if (method_exists($notifiable, 'hasActiveDeviceTokens') && $notifiable->hasActiveDeviceTokens()) {
            $channels[] = FcmChannel::class;
        }

        // Add WhatsApp if has phone
        if ($this->hasWhatsAppPhone($notifiable)) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->getNotificationData();
        $ticketUrl = config('app.dashboard_url')."/tickets/{$this->ticket->id}";

        if (get_class($notifiable) === \App\Models\Customer::class) {
            $ticketUrl = config('app.customer_mobile')."/tickets/{$this->ticket->id}";
        } elseif (get_class($notifiable) === \App\Models\Engineer::class) {
            $ticketUrl = config('app.engineer_mobile')."/tickets/{$this->ticket->id}";
        }

        return (new MailMessage)
            ->subject($data['title'])
            ->view('emails.notifications.ticket-event', [
                'title' => $data['title'],
                'body' => $data['body'],
                'ticket' => $this->ticket,
                'actionUrl' => $ticketUrl,
                'notifiable' => $notifiable,
            ]);
    }

    /**
     * Get the array representation of the notification (for database).
     */
    public function toArray(object $notifiable): array
    {
        $data = $this->getNotificationData();

        $notificationData = [
            'type' => 'ticket',
            'entity' => 'ticket',
            'entity_id' => $this->ticket->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'route' => $data['route'],
            'event_type' => $this->eventType,
        ];

        // Add branch information if available
        if ($this->ticket->assigned_branch_id) {
            $this->ticket->loadMissing('assignedBranch');
            $notificationData['branch_id'] = $this->ticket->assigned_branch_id;
            $notificationData['branch_name'] = $this->ticket->assignedBranch?->name ?? null;
        }

        // For status_changed events, persist structured old/new status values
        if ($this->eventType === 'status_changed') {
            $notificationData['old_status'] = $this->extraData['old_status'] ?? null;
            $notificationData['new_status'] = $this->extraData['new_status'] ?? null;
        }

        // Broadcast real-time notification for dashboard users
        if ($notifiable instanceof \App\Models\User) {
            try {
                \Illuminate\Support\Facades\Log::info('TicketEventNotification: about to dispatch NotificationSent', [
                    'user_id' => $notifiable->id ?? null,
                    'notification' => $notificationData,
                ]);

                event(new NotificationSent($notifiable->id, $notificationData));

                \Illuminate\Support\Facades\Log::info('TicketEventNotification: NotificationSent dispatched successfully', [
                    'user_id' => $notifiable->id ?? null,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('TicketEventNotification: failed to broadcast NotificationSent', [
                    'user_id' => $notifiable->id ?? null,
                    'notification' => $notificationData,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $notificationData;
    }

    /**
     * Get the FCM representation of the notification.
     */
    public function toFcm(object $notifiable): array
    {
        $data = $this->getNotificationData();

        return [
            'title' => $data['title'],
            'body' => $data['body'],
            'sound' => true,
            'data' => [
                'type' => 'ticket',
                'entity' => 'ticket',
                'entity_id' => (string) $this->ticket->id,
                'route' => $data['route'],
                'event_type' => $this->eventType,
            ],
        ];
    }

    /**
     * Get the WhatsApp representation of the notification.
     */
    public function toWhatsApp(object $notifiable): string
    {
        $data = $this->getNotificationData();

        return "*{$data['title']}*\n\n{$data['body']}\n\nرقم التذكرة: #{$this->ticket->id}";
    }

    /**
     * Get notification title and body based on event type
     */
    protected function getNotificationData(): array
    {
        $ticketId = $this->ticket->id;
        $customerName = $this->ticket->customer?->employee?->user?->name ?? 'عميل';

        return match ($this->eventType) {
            'created' => [
                'title' => 'تذكرة صيانة جديدة',
                'body' => "تم إنشاء تذكرة صيانة جديدة #{$ticketId} من قبل {$customerName}",
                'route' => "/tickets/{$ticketId}",
            ],
            'assigned' => [
                'title' => 'تم تعيين تذكرة صيانة لك',
                'body' => "تم تعيين تذكرة صيانة #{$ticketId} لك. يرجى المراجعة والقبول أو الرفض في أقرب وقت ممكن.",
                'route' => "/tickets/{$ticketId}",
            ],
            'status_changed' => [
                'title' => 'تغيير حالة تذكرة الصيانة',
                'body' => "تم تغيير حالة تذكرة الصيانة #{$ticketId} إلى ".($this->extraData['new_status'] ?? 'حالة جديدة'),
                'route' => "/tickets/{$ticketId}",
            ],
            'need_signature' => [
                'title' => 'مطلوب توقيع على تذكرة الصيانة',
                'body' => "تم إكمال الزيارة للتذكرة #{$ticketId}. يرجى التوقيع لإتمام العملية.",
                'route' => "/tickets/{$ticketId}",
            ],
            'engineer_signed' => [
                'title' => 'تم التوقيع من قبل المهندس',
                'body' => "تم التوقيع على التذكرة #{$ticketId} من قبل المهندس عبر التطبيق. إذا لم تقم بالتوقيع، يرجى التواصل مع الإدارة.",
                'route' => "/tickets/{$ticketId}",
            ],
            'customer_signed' => [
                'title' => 'تم توقيع العميل',
                'body' => "قام العميل بالتوقيع على التذكرة #{$ticketId}",
                'route' => "/tickets/{$ticketId}",
            ],
            default => [
                'title' => 'تحديث تذكرة الصيانة',
                'body' => "تم تحديث التذكرة #{$ticketId}",
                'route' => "/tickets/{$ticketId}",
            ],
        };
    }

    protected function hasEmail(object $notifiable): bool
    {
        return ! empty($notifiable->email);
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
