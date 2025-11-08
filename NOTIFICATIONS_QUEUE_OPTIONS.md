# خيارات التشغيل للإشعارات

## الوضع الحالي: ⚡ Synchronous (إرسال مباشر)

تم تعطيل الـ Queue، والإشعارات ترسل مباشرة عند حدوث الـ Event.

### ✅ المميزات
- لا يحتاج تشغيل Queue Worker
- بسيط وسهل
- الإشعارات ترسل فوراً

### ⚠️ العيوب
- قد يبطئ الـ Response إذا كان عدد المستلمين كبير
- إذا فشل إرسال إشعار، قد يؤثر على باقي العملية

---

## الخيارات البديلة

### 1️⃣ إرسال مباشر (الحالي) - Synchronous

**لا تحتاج شيء إضافي!** النظام يعمل مباشرة.

```php
// الكود يعمل بشكل مباشر
event(new TicketAssigned($ticket));
// ← الإشعارات ترسل هنا مباشرة
```

---

### 2️⃣ Queue بـ Database Driver (بدون Redis/Beanstalk)

#### الخطوات:

**1. تعديل `.env`:**
```env
QUEUE_CONNECTION=database
```

**2. إنشاء جدول الـ jobs:**
```bash
php artisan queue:table
php artisan migrate
```

**3. إرجاع ShouldQueue للكلاسات:**

في كل Notification و Listener، إرجع:
```php
class TicketEventNotification extends Notification implements ShouldQueue
{
    use Queueable;
```

**4. تشغيل Worker:**
```bash
# في terminal منفصل
php artisan queue:work

# أو في الخلفية
php artisan queue:work --daemon &
```

**✅ المميزات:**
- لا يحتاج Redis أو Beanstalk
- استخدام MySQL/PostgreSQL الموجود
- سهل التشغيل

---

### 3️⃣ Queue بـ Redis (الأفضل للـ Production)

#### الخطوات:

**1. تثبيت Redis:**
```bash
# على macOS
brew install redis
brew services start redis

# على Ubuntu/Linux
sudo apt install redis-server
sudo systemctl start redis
```

**2. تثبيت PHP Redis Extension:**
```bash
# macOS (Herd يجي مع Redis extension جاهز)
# أو
pecl install redis
```

**3. تعديل `.env`:**
```env
QUEUE_CONNECTION=redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

**4. نفس الخطوة 3 و 4 من الخيار السابق**

**✅ المميزات:**
- أسرع بكثير من Database
- يتحمل ضغط أكبر
- الخيار الأمثل للـ Production

---

### 4️⃣ Queue بـ Sync (للتطوير فقط)

```env
QUEUE_CONNECTION=sync
```

هذا مثل الإرسال المباشر لكن مع إمكانية التحويل للـ Queue لاحقاً.

---

### 5️⃣ حل وسط: إرسال بعض الإشعارات في الـ Queue وبعضها مباشر

يمكنك جعل الـ Email و WhatsApp في الـ Queue، والـ Database و FCM مباشر:

**إنشاء Notification جديدة للـ Email فقط:**

```php
// app/Notifications/V1/Async/AsyncEmailNotification.php
class AsyncEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;
    
    public function via($notifiable): array
    {
        return ['mail']; // Email فقط
    }
    
    // ... باقي الكود
}
```

**في الـ Listener:**

```php
public function handle(TicketAssigned $event): void
{
    $ticket = $event->ticket;
    
    // إرسال Database & FCM مباشر (سريع)
    $engineer->notify(new TicketEventNotification($ticket, 'assigned'));
    
    // Email & WhatsApp في الـ Queue (بطيء)
    $engineer->notify(new AsyncEmailNotification($ticket));
}
```

---

## 🎯 التوصيات

### للتطوير (Development):
**الوضع الحالي (Synchronous)** ← الأفضل

### للإنتاج (Production):
**Queue بـ Redis** ← الأفضل أداءً

### إذا ما عندك Redis:
**Queue بـ Database** ← حل وسط ممتاز

---

## 🔄 كيف تحول من Synchronous إلى Queue؟

### الطريقة السريعة:

**1. ارجع الـ implements و use:**

```bash
# في Terminal
cd /Users/hanafawy/Herd/api.biolab

# ابحث واستبدل في كل الملفات:
# من:
# class X extends Notification
# {
#     // use Queueable;

# إلى:
# class X extends Notification implements ShouldQueue
# {
#     use Queueable;
```

**2. اختر Queue Driver:**
```env
QUEUE_CONNECTION=database  # أو redis أو sync
```

**3. شغل Worker:**
```bash
php artisan queue:work
```

✅ خلاص! النظام يعمل بالـ Queue

---

## 🛠️ Supervisor (لتشغيل Worker دائماً في Production)

إذا اخترت الـ Queue، محتاج تشغل الـ Worker دائماً:

**ملف Supervisor:** `/etc/supervisor/conf.d/laravel-worker.conf`

```ini
[program:laravel-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/api.biolab/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=your-user
numprocs=4
redirect_stderr=true
stdout_logfile=/path/to/api.biolab/storage/logs/worker.log
stopwaitsecs=3600
```

ثم:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start laravel-worker:*
```

---

## 📊 مقارنة سريعة

| الميزة | Synchronous | Queue (Database) | Queue (Redis) |
|--------|-------------|------------------|---------------|
| السرعة | متوسطة | جيدة | ممتازة |
| سهولة التشغيل | ⭐⭐⭐⭐⭐ | ⭐⭐⭐⭐ | ⭐⭐⭐ |
| التكلفة | مجاني | مجاني | Redis server |
| للـ Production | ❌ | ✅ | ✅✅✅ |
| يحتاج Worker | ❌ | ✅ | ✅ |

---

## 💡 نصيحتي

**للبداية:** استخدم الوضع الحالي (Synchronous)

**بعد فترة:** حول للـ Queue بـ Database

**في Production:** استخدم Redis + Supervisor

---

الكود مرن ويقدر يعمل بأي طريقة! 🚀

