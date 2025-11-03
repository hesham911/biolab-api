# أوامر الهجرة على السيرفر - دليل كامل

## 🔧 الإعداد الأولي

### 1. حذف البيانات من قاعدة البيانات الجديدة
```sql
-- يمكنك استخدام phpMyAdmin أو MySQL CLI لتنفيذ هذا:
SET FOREIGN_KEY_CHECKS=0;
TRUNCATE TABLE sales_order_events;
TRUNCATE TABLE sales_orders;
TRUNCATE TABLE ticket_actions;
TRUNCATE TABLE ticket_report_signatures;
TRUNCATE TABLE ticket_report_forms;
TRUNCATE TABLE ticket_visits;
TRUNCATE TABLE tickets;
TRUNCATE TABLE product_serials;
TRUNCATE TABLE products;
TRUNCATE TABLE branchables;
TRUNCATE TABLE employees;
TRUNCATE TABLE legacy_user_ids;
TRUNCATE TABLE stockers;
TRUNCATE TABLE deliveries;
TRUNCATE TABLE exhibitions;
TRUNCATE TABLE sellers;
TRUNCATE TABLE engineers;
TRUNCATE TABLE users;
TRUNCATE TABLE branches;
TRUNCATE TABLE customers;
TRUNCATE TABLE organizations;
TRUNCATE TABLE organization_types;
TRUNCATE TABLE received_by_options;
TRUNCATE TABLE media;
TRUNCATE TABLE import_state;
SET FOREIGN_KEY_CHECKS=1;
```

### 2. حذف ملفات التقارير
```bash
# حذف جميع ملفات التقارير
rm -rf storage/app/public/reports/*
rm -rf storage/app/public/import-reports/*
```

---

## 📋 الأوامر الأساسية (بترتيب التشغيل)

### 3. تشغيل Migrations
```bash
php artisan migrate
```

### 4. تشغيل الهجرة الكاملة
```bash
php artisan legacy:migrate:all
```
هذا الأمر يقوم بـ:
- تنظيف البيانات الموجودة
- تشغيل Seeders (World, Permissions, Company Organization)
- نقل Organizations & Customers
- نقل Products & Equipment
- نقل Branches
- نقل Users & Employees
- نقل Tickets & Visits
- إصلاح Ticket Statuses تلقائياً
- نقل Sales Orders
- إنشاء تقرير نهائي

**⏱️ الوقت المتوقع:** حوالي 3-5 دقائق (حسب حجم البيانات)

---

## 🔍 الأوامر التكميلية (بعد الهجرة الكاملة)

### 5. إصلاح التذاكر المتبقية (مهم جداً ✅)
```bash
php artisan legacy:fix:tickets
```
هذا الأمر يقوم بـ:
- إنشاء product_serials للمعدات بدون رقم تسلسلي
- تعيين المهندسين والفروع للتذاكر المتبقية
- البحث عن الملفات المفقودة

**متى تستخدمه:** دائماً بعد `legacy:migrate:all` لضمان 100% نقل

---

## 📊 أوامر التحقق والتحليل (اختيارية)

### 6. تحليل بيانات التذاكر
```bash
php artisan legacy:analyze:tickets
```
لإنتاج تقرير تحليل شامل للمشاكل المتبقية

### 7. إصلاح شامل للتذاكر (إذا كانت هناك مشاكل متقدمة)
```bash
# معاينة فقط (Dry-run)
php artisan legacy:fix:tickets:comprehensive --dry --all

# تطبيق الإصلاحات
php artisan legacy:fix:tickets:comprehensive --all
```
يقوم بـ:
- إصلاح Status issues
- إصلاح Visit issues
- إنشاء Timeline entries

### 8. إصلاح Report Forms
```bash
php artisan legacy:fix:report-forms
```

### 9. إصلاح المهندسين فقط (إذا لزم الأمر)
```bash
php artisan legacy:fix:ticket-engineers
```

### 10. إصلاح Status فقط (إذا لزم الأمر)
```bash
php artisan legacy:fix:ticket-status
```

### 11. ربط الملفات المفقودة
```bash
php artisan legacy:attach:missing-docs
```

---

## ✅ التحقق النهائي

### 12. التحقق من النتائج يدوياً
```bash
php artisan tinker
```
ثم تنفيذ:
```php
// التحقق من إجمالي التذاكر
DB::table('tickets')->count();

// التحقق من التذاكر مع معدات
DB::table('tickets')->whereNotNull('product_serial_id')->count();

// التحقق من التذاكر مع مهندسين
DB::table('tickets')->whereNotNull('assigned_engineer_id')->count();

// التحقق من التذاكر مع فروع
DB::table('tickets')->whereNotNull('assigned_branch_id')->count();

// يجب أن تكون جميع الأرقام متساوية (100%)
```

---

## 📝 ملخص سريع للأوامر الأساسية

```bash
# 1. حذف البيانات والملفات (يدوياً)
# 2. Migrations
php artisan migrate

# 3. الهجرة الكاملة
php artisan legacy:migrate:all

# 4. إصلاح التذاكر المتبقية (مهم!)
php artisan legacy:fix:tickets

# 5. التحقق من النتائج
php artisan tinker
```

---

## 🎯 الأوامر الأساسية فقط (الحد الأدنى)

إذا كنت تريد الأوامر الأساسية فقط:

```bash
php artisan migrate
php artisan legacy:migrate:all
php artisan legacy:fix:tickets
```

هذه الثلاثة أوامر تكفي لإتمام الهجرة بنجاح!

---

## ⚠️ ملاحظات مهمة

1. **يجب تشغيل `legacy:fix:tickets` دائماً** بعد `legacy:migrate:all` لضمان نقل 100%
2. الأوامر الاختيارية (6-11) تستخدم فقط إذا كانت هناك مشاكل محددة
3. تأكد من وجود اتصال بقاعدة البيانات القديمة (mysql_legacy) قبل البدء
4. تأكد من وجود مساحة كافية على القرص الصلب
5. احتفظ بنسخة احتياطية قبل البدء

---

## 📄 التقارير

بعد اكتمال الهجرة، ستجد التقارير في:
- `storage/app/public/reports/migration_summary_YYYY-MM-DD_HHMMSS.txt`
- `storage/app/public/reports/migration_tests_summary.txt`
- `storage/app/public/legacy_analysis_report.json` (إذا استخدمت `legacy:analyze:tickets`)

