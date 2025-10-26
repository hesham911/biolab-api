# دليل نقل البيانات من النظام القديم (Legacy Migration Guide)

## المتطلبات الأساسية

### 1. التأكد من إعدادات قواعد البيانات

تأكد من أن ملف `.env` يحتوي على الإعدادات التالية:

```env
# قاعدة البيانات الجديدة (الوجهة)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=biolab-new
DB_USERNAME=root
DB_PASSWORD=

# قاعدة البيانات القديمة (المصدر)
LEGACY_DB_HOST=127.0.0.1
LEGACY_DB_PORT=3306
LEGACY_DB_DATABASE=old-bio-lab
LEGACY_DB_USERNAME=root
LEGACY_DB_PASSWORD=

# إعدادات النقل
IMPORT_FALLBACK_COUNTRY_ID=64  # مصر
IMPORT_FALLBACK_STATE_ID=3224  # القاهرة (مثال)
IMPORT_EMAIL_DOMAIN=biolab.local
IMPORT_PASSWORD_LENGTH=12
IMPORT_DEFAULT_COUNTRY_CODE=+20
```

### 2. النسخ الاحتياطي (مهم جداً!)

قبل البدء، قم بعمل نسخة احتياطية كاملة من قاعدتي البيانات:

```bash
# نسخ احتياطي للقديمة
mysqldump -u root -p old-bio-lab > backup_old_$(date +%Y%m%d_%H%M%S).sql

# نسخ احتياطي للجديدة
mysqldump -u root -p biolab-new > backup_new_$(date +%Y%m%d_%H%M%S).sql
```

## خطوات التنفيذ

### الخطوة 1: إعادة تهيئة قاعدة البيانات الجديدة

هذه الخطوة ستحذف جميع البيانات الموجودة وتعيد إنشاء الجداول من الصفر:

```bash
cd /Users/hanafawy/Herd/api.biolab

# إعادة تهيئة قاعدة البيانات وتشغيل الـ seeder
php artisan migrate:fresh --seed --seeder=CompanyOrganizationSeeder
```

**ملاحظة مهمة:** هذا الأمر سيحذف **كل البيانات** في قاعدة البيانات الجديدة. تأكد من أنك قمت بعمل نسخة احتياطية أولاً!

### الخطوة 2: تجربة النقل (Dry Run)

قبل النقل الفعلي، نقوم بتجربة بدون كتابة للتأكد من أن كل شيء يعمل بشكل صحيح:

```bash
# تجربة مع حد أقصى 100 سجل لكل جدول
php artisan legacy:migrate:part1 --dry --company-org-id=1 --limit=100
```

سيقوم هذا الأمر بـ:
- قراءة البيانات من القاعدة القديمة
- معالجة التحويلات
- إنشاء تقارير CSV بدون كتابة في القاعدة الجديدة

**تحقق من التقارير:**
```bash
ls -lh storage/app/import-reports/
```

ستجد الملفات التالية:
- `areas_matched.csv` - المناطق التي تم مطابقتها مع المدن
- `areas_unmatched.csv` - المناطق التي لم يتم مطابقتها (تحتاج مراجعة يدوية)
- `customers_credentials.csv` - بيانات تسجيل الدخول للعملاء المُنشأة

### الخطوة 3: مراجعة المناطق غير المطابقة

افتح ملف `storage/app/import-reports/areas_unmatched.csv` وراجع المناطق التي لم يتم مطابقتها.

**الحلول الممكنة:**
1. إضافة المدن الناقصة يدوياً إلى جدول `cities`
2. تعديل أسماء المناطق في القاعدة القديمة لتطابق أسماء المدن الموجودة
3. قبول استخدام القيم الافتراضية (fallback) من `.env`

### الخطوة 4: النقل الفعلي

بعد التأكد من صحة الـ dry run، قم بتنفيذ النقل الفعلي:

```bash
# نقل كامل بدون حد أقصى
php artisan legacy:migrate:part1 --company-org-id=1
```

**سيقوم هذا الأمر بـ:**
1. نقل `type_customer` → `organization_types`
2. معالجة `areas_branch` ومطابقة المدن
3. نقل `customers` → `organizations` + إنشاء فرع رئيسي لكل منظمة
4. إنشاء حسابات المستخدمين (owner + employees) لكل عميل
5. نقل `branches` (فروع الشركة) → `branches` تحت organization_id=1

### الخطوة 5: التحقق من النتائج

```bash
# التحقق من عدد المنظمات
mysql -u root -p biolab-new -e "SELECT COUNT(*) as organizations FROM organizations;"

# التحقق من عدد الفروع
mysql -u root -p biolab-new -e "SELECT COUNT(*) as branches FROM branches;"

# التحقق من عدد العملاء
mysql -u root -p biolab-new -e "SELECT COUNT(*) as customers FROM customers;"

# التحقق من عدد الموظفين
mysql -u root -p biolab-new -e "SELECT COUNT(*) as employees FROM employees WHERE type='customer';"
```

### الخطوة 6: استخراج بيانات الدخول

```bash
# نسخ ملف بيانات الدخول إلى مكان آمن
cp storage/app/import-reports/customers_credentials.csv ~/Desktop/customer_credentials_$(date +%Y%m%d).csv
```

**⚠️ تحذير أمني:** هذا الملف يحتوي على كلمات المرور. احفظه في مكان آمن ولا تشاركه!

## استئناف عملية النقل (Resume)

إذا توقفت عملية النقل لأي سبب، يمكنك استئنافها من حيث توقفت:

```bash
php artisan legacy:migrate:part1 --resume --company-org-id=1
```

## التحقق من صحة البيانات

### 1. التحقق من المنظمات والأنواع

```sql
-- التحقق من أنواع المنظمات
SELECT code, name_ar, name_en, role_scope FROM organization_types WHERE code LIKE 'legacy-%';

-- التحقق من المنظمات
SELECT id, name_ar, name_en, type_id, role FROM organizations LIMIT 10;
```

### 2. التحقق من الفروع

```sql
-- فروع الشركة (vendor)
SELECT b.id, b.name_ar, b.organization_id, o.name_ar as org_name
FROM branches b
JOIN organizations o ON b.organization_id = o.id
WHERE o.role = 'vendor'
LIMIT 10;

-- الفروع الرئيسية للعملاء
SELECT b.id, b.name_ar, b.organization_id, o.name_ar as org_name
FROM branches b
JOIN organizations o ON b.organization_id = o.id
WHERE o.role = 'client' AND b.name_ar = 'الفرع الرئيسي'
LIMIT 10;
```

### 3. التحقق من الحسابات

```sql
-- التحقق من العملاء والموظفين
SELECT 
    c.id as customer_id,
    e.id as employee_id,
    e.name,
    e.email,
    c.organization_id,
    e.type
FROM customers c
JOIN employees e ON e.employable_id = c.id AND e.employable_type = 'App\\Models\\Customer'
LIMIT 10;

-- التحقق من الهواتف
SELECT 
    p.id,
    p.phoneable_type,
    p.phoneable_id,
    p.number,
    p.country_code,
    p.is_primary
FROM phones p
WHERE p.phoneable_type = 'App\\Models\\Customer'
LIMIT 10;
```

### 4. التحقق من ربط العملاء بالفروع

```sql
SELECT 
    bc.customer_id,
    bc.branch_id,
    c.organization_id,
    b.name_ar as branch_name
FROM branch_customer bc
JOIN customers c ON bc.customer_id = c.id
JOIN branches b ON bc.branch_id = b.id
LIMIT 10;
```

## المشاكل الشائعة وحلولها

### 1. خطأ: "SQLSTATE[HY000] [2002] Connection refused"

**السبب:** لا يمكن الاتصال بقاعدة البيانات.

**الحل:**
- تأكد من أن MySQL يعمل: `mysql.server status`
- تأكد من صحة بيانات الاتصال في `.env`

### 2. خطأ: "SQLSTATE[42S02]: Base table or view not found"

**السبب:** الجداول غير موجودة في قاعدة البيانات.

**الحل:**
```bash
php artisan migrate:fresh
```

### 3. خطأ: "Integrity constraint violation"

**السبب:** قيود المفاتيح الأجنبية.

**الحل:**
- تأكد من وجود `country_id` و `state_id` في `.env`
- أو اجعلهما nullable في الـ migration مؤقتاً

### 4. بعض المناطق لم يتم مطابقتها

**السبب:** أسماء المناطق في القاعدة القديمة لا تطابق أسماء المدن في الجديدة.

**الحل:**
- راجع `areas_unmatched.csv`
- أضف المدن الناقصة أو عدّل الأسماء في القاعدة القديمة

## بعد النقل

### 1. إرسال بيانات الدخول للعملاء

استخدم ملف `customers_credentials.csv` لإرسال بيانات الدخول للعملاء عبر:
- البريد الإلكتروني
- الرسائل النصية (SMS)
- WhatsApp

### 2. إضافة المعدات (Equipment)

المرحلة التالية ستكون نقل بيانات المعدات من `cstm_equipment`:
```bash
# سيتم إضافة هذا الأمر لاحقاً
php artisan legacy:migrate:part2 --equipment
```

### 3. التنظيف والصيانة

```bash
# تنظيف الـ cache
php artisan cache:clear
php artisan config:clear
php artisan route:clear

# إعادة بناء الفهارس إذا لزم الأمر
php artisan db:seed --class=IndexesSeeder
```

## ملاحظات مهمة

1. **كلمات المرور المُنشأة:** 
   - تم توليدها عشوائياً بطول 12 حرف
   - يجب إرسالها للعملاء لتغييرها عند أول تسجيل دخول

2. **البريد الإلكتروني:**
   - صيغة: `legacy+owner-{cstm_id}@biolab.local`
   - يمكن تغيير النطاق من `config/legacy_import.php`

3. **الهواتف:**
   - تم تنظيفها وإضافة رمز الدولة الافتراضي (+20)
   - الهاتف الأول يُعتبر primary

4. **الفروع:**
   - كل منظمة عميل لها فرع رئيسي واحد
   - جميع المستخدمين مربوطون بالفرع الرئيسي
   - فروع الشركة (company branches) تحت organization_id=1

## الدعم

إذا واجهت أي مشكلة:
1. راجع ملفات الـ logs: `storage/logs/laravel.log`
2. راجع التقارير في: `storage/app/import-reports/`
3. تحقق من قاعدة البيانات مباشرة باستخدام SQL

## التراجع (Rollback)

إذا احتجت التراجع عن عملية النقل:

```bash
# استرجاع النسخة الاحتياطية
mysql -u root -p biolab-new < backup_new_YYYYMMDD_HHMMSS.sql

# أو إعادة تهيئة كاملة
php artisan migrate:fresh
```

