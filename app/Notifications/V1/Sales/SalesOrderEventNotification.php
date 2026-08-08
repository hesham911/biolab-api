<?php

namespace App\Notifications\V1\Sales;

use App\Events\NotificationSent;
use App\Http\Resources\V1\SalesTickets\SalesParticipantResource;
use App\Models\SalesOrder;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SalesOrderEventNotification extends Notification
{
    // use Queueable; // معطل للإرسال المباشر

    public function __construct(
        public SalesOrder $salesOrder,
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
        $orderUrl = config('app.dashboard_url')."/sales-orders/{$this->salesOrder->id}";

        // Adjust URL based on notifiable type
        $notifiableClass = get_class($notifiable);
        if ($notifiableClass === \App\Models\Customer::class) {
            $orderUrl = config('app.customer_mobile')."/sales-orders/{$this->salesOrder->id}";
        } elseif (in_array($notifiableClass, [
            \App\Models\Seller::class,
            \App\Models\Exhibition::class,
            \App\Models\Stocker::class,
            \App\Models\Delivery::class,
        ])) {
            $orderUrl = config('app.employee_mobile')."/sales-orders/{$this->salesOrder->id}";
        }

        return (new MailMessage)
            ->subject($data['title'])
            ->view('emails.notifications.sales-event', [
                'title' => $data['title'],
                'body' => $data['body'],
                'salesOrder' => $this->salesOrder,
                'actionUrl' => $orderUrl,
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
            'type' => 'sales',
            'entity' => 'sales_order',
            'entity_id' => $this->salesOrder->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'route' => $data['route'],
            'event_type' => $this->eventType,
        ];

        // Add branch information if available
        if ($this->salesOrder->branch_id) {
            $this->salesOrder->loadMissing('branch');
            $notificationData['branch_id'] = $this->salesOrder->branch_id;
            $notificationData['branch_name'] = $this->salesOrder->branch?->name ?? null;
        }

        // Current stage + assignee only. No `action_by` is emitted: the actor
        // recorded on sales_order_events is the receiving entity on several
        // workflow paths, so publishing it would misattribute the action.
        $notificationData['current_stage'] = $this->salesOrder->status?->value;
        $notificationData['current_assignee'] = $this->resolveCurrentAssigneePayload();

        // For status_changed events, persist structured old/new status values
        if ($this->eventType === 'status_changed') {
            $notificationData['old_status'] = $this->extraData['old_status'] ?? null;
            $notificationData['new_status'] = $this->extraData['new_status'] ?? null;
        }

        // Broadcast real-time notification for dashboard users
        if ($notifiable instanceof \App\Models\User) {
            try {
                event(new NotificationSent($notifiable->id, $notificationData));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('SalesOrderEventNotification: failed to broadcast NotificationSent', [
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
                'type' => 'sales',
                'entity' => 'sales_order',
                'entity_id' => (string) $this->salesOrder->id,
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

        return "*{$data['title']}*\n\n{$data['body']}\n\nرقم الطلب: {$this->salesOrder->code}";
    }

    /**
     * Get notification title and body based on event type
     */
    /**
     * @return array<string, mixed>|null
     */
    protected function resolveCurrentAssigneePayload(): ?array
    {
        $this->salesOrder->loadMissing(['exhibition.employee', 'stocker.employee', 'delivery.employee', 'customer.employee', 'seller.employee', 'latestEvent']);

        $assignee = $this->salesOrder->resolveCurrentAssignee();

        if (! $assignee) {
            return null;
        }

        return [
            'id' => $assignee['model']->getKey(),
            'name' => SalesParticipantResource::resolveName($assignee['model']),
            'type' => $assignee['type'],
            'role' => $assignee['role'],
        ];
    }

    protected function getNotificationData(): array
    {
        $orderCode = $this->salesOrder->code;

        return match ($this->eventType) {
            'created' => [
                'title' => 'طلب بيع جديد',
                'body' => "تم إنشاء طلب بيع جديد {$orderCode}",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'assigned_to_exhibition' => [
                'title' => 'تم تحويل طلب بيع لك',
                'body' => "تم تحويل طلب البيع {$orderCode} إليك من مندوب المبيعات",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'assigned_to_stocker' => [
                'title' => 'تم تحويل طلب بيع لك',
                'body' => "تم تحويل طلب البيع {$orderCode} إليك من مندوب المعرض",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'assigned_to_delivery' => [
                'title' => 'تم تحويل طلب بيع لك',
                'body' => "تم تحويل طلب البيع {$orderCode} إليك من مندوب المخزن",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'out_for_delivery' => [
                'title' => 'الطلب في الطريق للتوصيل',
                'body' => "طلبك {$orderCode} في الطريق للتوصيل إليك",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'delivered' => [
                'title' => 'تم توصيل الطلب',
                'body' => "تم توصيل طلب البيع {$orderCode} بنجاح",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'delivery_failed' => [
                'title' => 'تعذر توصيل الطلب',
                'body' => "تعذر توصيل طلب البيع {$orderCode}".
                    ($this->salesOrder->delivery_failure_reason ? ' - '.$this->salesOrder->delivery_failure_reason->label() : ''),
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'on_hold' => [
                'title' => 'تم توقف الطلب',
                'body' => "تم إيقاف طلب البيع {$orderCode} مؤقتاً",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'cancelled' => [
                'title' => 'تم إلغاء الطلب',
                'body' => "تم إلغاء طلب البيع {$orderCode}",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            'status_changed' => [
                'title' => 'تغيير حالة طلب البيع',
                'body' => "تم تغيير حالة الطلب {$orderCode} إلى ".$this->statusLabel($this->extraData['new_status'] ?? null),
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
            default => [
                'title' => 'تحديث طلب البيع',
                'body' => "تم تحديث الطلب {$orderCode}",
                'route' => "/sales-orders/{$this->salesOrder->id}",
            ],
        };
    }

    /**
     * Human-readable status name. Falls back to the raw code so an unknown or
     * newly added status can never render an empty notification body.
     */
    protected function statusLabel(?string $status): string
    {
        if (! $status) {
            return 'حالة جديدة';
        }

        $key = 'sales_orders.status.'.$status;

        return trans()->has($key) ? trans($key) : $status;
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
