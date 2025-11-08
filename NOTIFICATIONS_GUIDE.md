# Multi-Channel Notifications System

نظام إشعارات متعدد القنوات للتذاكر وطلبات البيع مع دعم Firebase FCM، Email، WhatsApp، والإشعارات داخل الداشبورد.

## المميزات

- ✅ إشعارات الداشبورد (Database Notifications)
- ✅ إشعارات Firebase FCM مع صوت
- ✅ إشعارات البريد الإلكتروني (Email)
- ✅ إشعارات WhatsApp
- ✅ تصفية الإشعارات حسب الفروع والصلاحيات
- ✅ دعم جميع الأدوار (Users, Customers, Engineers, Sellers, Exhibitions, Stockers, Deliveries)

## المكونات الأساسية

### 1. Database Tables

#### `notifications` - لحفظ الإشعارات في قاعدة البيانات
```sql
- id (uuid)
- type (string)
- notifiable_type (string)
- notifiable_id (bigint)
- data (text)
- read_at (timestamp)
- created_at, updated_at
```

#### `device_tokens` - لحفظ توكنات Firebase للأجهزة
```sql
- id (bigint)
- tokenable_type (string)
- tokenable_id (bigint)
- token (string, unique)
- platform (enum: android, ios, web)
- device_name (string)
- last_used_at (timestamp)
- created_at, updated_at
```

### 2. Models & Traits

- **DeviceToken**: موديل لإدارة توكنات الأجهزة
- **HasDeviceTokens**: Trait يضاف لجميع النماذج التي تستقبل إشعارات

### 3. Notification Classes

#### Ticket Notifications
- `App\Notifications\V1\Tickets\TicketEventNotification`
  - created: تذكرة جديدة
  - assigned: تم التعيين للمهندس
  - status_changed: تغيير الحالة
  - need_signature: مطلوب توقيع
  - engineer_signed: توقيع المهندس
  - customer_signed: توقيع العميل

#### Sales Order Notifications
- `App\Notifications\V1\Sales\SalesOrderEventNotification`
  - created: طلب جديد
  - assigned_to_exhibition: تحويل لمندوب المعرض
  - assigned_to_stocker: تحويل لمندوب المخزن
  - assigned_to_delivery: تحويل لمندوب التوصيل
  - out_for_delivery: في الطريق للتوصيل
  - delivered: تم التوصيل
  - on_hold: تم الإيقاف
  - cancelled: تم الإلغاء

### 4. Services

#### FcmService
خدمة إرسال إشعارات Firebase مع دعم الصوت والبيانات المخصصة.

```php
use App\Services\V1\Push\FcmService;

$fcmService = app(FcmService::class);
$fcmService->sendToTokens($tokens, $title, $body, $data, $withSound = true);
```

#### NotificationRecipientResolver
خدمة لتحديد المستلمين حسب الصلاحيات والفروع.

```php
use App\Services\V1\Notifications\NotificationRecipientResolver;

$resolver = app(NotificationRecipientResolver::class);
$users = $resolver->getTicketRecipients($ticket);
$users = $resolver->getSalesOrderRecipients($salesOrder);
```

### 5. Channels

- **FcmChannel**: قناة Firebase Cloud Messaging
- **WhatsAppChannel**: قناة WhatsApp (Facebook API أو Sendsnefru)

## API Endpoints

### Device Token Management

#### تسجيل جهاز جديد
```http
POST /api/v1/devices/register
Authorization: Bearer {token}

{
  "token": "fcm-device-token",
  "platform": "android",
  "device_name": "Samsung Galaxy S21"
}
```

#### إلغاء تسجيل جهاز
```http
DELETE /api/v1/devices/{token}
Authorization: Bearer {token}
```

#### قائمة الأجهزة المسجلة
```http
GET /api/v1/devices
Authorization: Bearer {token}
```

### Dashboard Notifications

#### آخر 5 إشعارات غير مقروءة (للنافبار)
```http
GET /api/v1/dashboard/notifications/unread?limit=5
Authorization: Bearer {token}
```

#### عدد الإشعارات غير المقروءة
```http
GET /api/v1/dashboard/notifications/unread-count
Authorization: Bearer {token}
```

#### جميع الإشعارات مع فلترة
```http
GET /api/v1/dashboard/notifications?type=ticket&status=unread&page=1
Authorization: Bearer {token}

Query Parameters:
- type: ticket | sales
- status: read | unread
- per_page: عدد العناصر في الصفحة (default: 15)
```

#### تعليم إشعار كمقروء
```http
POST /api/v1/dashboard/notifications/{id}/read
Authorization: Bearer {token}
```

#### تعليم جميع الإشعارات كمقروءة
```http
POST /api/v1/dashboard/notifications/read-all
Authorization: Bearer {token}
```

## Events & Listeners

### Ticket Events
- `TicketRequested` → `SendTicketCreatedNotification`
- `TicketAssigned` → `SendTicketAssignedNotificationExtended`
- `TicketStatusChanged` → `SendTicketStatusChangedNotification`

### Sales Order Events
- `SalesOrderCreated` → `SendSalesOrderCreatedNotification`
- `SalesOrderStatusChanged` → `SendSalesOrderStatusChangedNotification`

## سيناريوهات الإشعارات

### مستخدمي الداشبورد (Users)
- إشعار عند إنشاء تذكرة صيانة جديدة
- إشعار عند تغيير حالة تذكرة
- إشعار عند إنشاء طلب بيع جديد
- إشعار عند تغيير حالة طلب بيع

### العملاء (Customers)
- إشعار عند احتياج توقيع (NEED_SIGNATURE)
- إشعار عند توقيع المهندس من التطبيق
- إشعار عند خروج طلب البيع للتوصيل (OUT_FOR_DELIVERY)

### المهندسين (Engineers)
- إشعار عند تعيين تذكرة صيانة
- إشعار عند توقيع العميل

### مندوبي المبيعات (Sellers)
- إشعار عند إيقاف الطلب (ON_HOLD)
- إشعار عند توصيل الطلب (DELIVERED)
- إشعار عند إلغاء الطلب (CANCELLED)

### مندوبي المعرض (Exhibitions)
- إشعار عند تحويل طلب من Seller
- إشعارات تغيير الحالة (ON_HOLD, DELIVERED, CANCELLED)

### مندوبي المخزن (Stockers)
- إشعار عند تحويل طلب من Exhibition
- إشعار عند التوصيل (DELIVERED)

### مندوبي التوصيل (Deliveries)
- إشعار عند تحويل طلب من Stocker

## Configuration

### Firebase Setup
```env
FIREBASE_CREDENTIALS=/path/to/firebase-credentials.json
```

أو استخدام متغيرات البيئة:
```env
FIREBASE_PROJECT=your-project-id
GOOGLE_APPLICATION_CREDENTIALS=/path/to/credentials.json
```

### WhatsApp Setup

#### Facebook API
```env
# في config/auth_otp.php
WHATSAPP_TOKEN=your-facebook-token
WHATSAPP_PHONE_NUMBER_ID=your-phone-number-id
```

#### Sendsnefru
```env
SENDSNEFRU_APP_KEY=your-app-key
SENDSNEFRU_AUTH_KEY=your-auth-key
SENDSNEFRU_SANDBOX=false
```

## Usage Examples

### إرسال إشعار يدوي

```php
use App\Notifications\V1\Tickets\TicketEventNotification;

$ticket = Ticket::find(1);
$user = User::find(1);

$user->notify(new TicketEventNotification($ticket, 'created'));
```

### تسجيل Device Token

```php
$user = Auth::user();
$user->registerDeviceToken(
    'fcm-token-here',
    'android',
    'Samsung Galaxy S21'
);
```

### الحصول على FCM Tokens

```php
$tokens = $user->getFcmTokens();
// Returns array of active tokens
```

## Testing

تشغيل الاختبارات:

```bash
php artisan test --filter=Notifications
```

## Migration

تشغيل الـ migrations:

```bash
php artisan migrate
```

## Queue Processing

جميع الإشعارات تعمل على الـ Queue لتحسين الأداء:

```bash
php artisan queue:work
```

## Troubleshooting

### مشكلة: الإشعارات لا تصل

1. تأكد من تشغيل Queue Worker
2. تأكد من صحة Firebase Credentials
3. تحقق من Logs: `storage/logs/laravel.log`

### مشكلة: WhatsApp لا يرسل

1. تحقق من صحة المفاتيح في `.env`
2. تأكد من أن الرقم في صيغة E.164
3. تحقق من السجلات

### مشكلة: Database notifications لا تظهر

1. تأكد من وجود جدول `notifications`
2. تأكد من أن الـ Model يستخدم `Notifiable` trait

## Support

للدعم والأسئلة، يرجى الرجوع إلى فريق التطوير.

