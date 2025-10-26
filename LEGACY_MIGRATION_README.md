# نظام نقل البيانات من النظام القديم

## نظرة عامة

تم تطوير نظام كامل لنقل البيانات من قاعدة البيانات القديمة (old-bio-lab) إلى النظام الجديد (biolab-new) مع الحفاظ على سلامة البيانات وإنشاء حسابات مستخدمين آمنة.

## الملفات الهامة

| الملف | الوصف |
|------|--------|
| `MIGRATION_GUIDE.md` | **دليل شامل** لخطوات التنفيذ من الصفر |
| `MIGRATION_COMPLETE.md` | **تقرير النتائج** بعد اكتمال النقل |
| `config/legacy_import.php` | إعدادات النقل |
| `app/Console/Commands/LegacyMigratePart1.php` | الكوماند الرئيسي |

## الاستخدام السريع

### للتشغيل لأول مرة

```bash
# 1. تهيئة القاعدة
php artisan migrate:fresh --force
php -d memory_limit=512M artisan db:seed --class=WorldSeeder --force
php artisan db:seed --class=CompanyOrganizationSeeder --force

# 2. تجربة مع حد صغير
php artisan legacy:migrate:part1 --dry --company-org-id=1 --limit=10

# 3. النقل الكامل
php artisan legacy:migrate:part1 --company-org-id=1
```

### للتحقق من النتائج

```bash
# عرض إحصائيات
php artisan tinker --execute="
echo 'Organizations: ' . DB::table('organizations')->count() . PHP_EOL;
echo 'Branches: ' . DB::table('branches')->count() . PHP_EOL;
echo 'Customers: ' . DB::table('customers')->count() . PHP_EOL;
"

# عرض التقارير
ls -lh storage/app/public/import-reports/
head storage/app/public/import-reports/customers_credentials.csv
```

## البنية المعمارية

```
app/Services/LegacyImport/
├── Readers/              # قراءة البيانات من القديم
│   ├── TypeCustomerReader.php
│   ├── CustomersReader.php
│   ├── AreasBranchReader.php
│   └── BranchesReader.php
│
├── Transformers/         # تحويل البيانات
│   ├── OrganizationTransformer.php
│   ├── CompanyBranchTransformer.php
│   └── CityResolver.php
│
├── Writers/              # كتابة البيانات في الجديد
│   ├── OrgTypeWriter.php
│   ├── OrganizationWriter.php
│   ├── BranchWriter.php
│   └── AccountWriter.php
│
├── StateStore.php        # حفظ التقدم والـ ID maps
├── ReportWriter.php      # إنشاء تقارير CSV
└── Part1Importer.php     # المنسق الرئيسي
```

## المراحل (Phases)

### Phase 1: TypeCustomer → OrganizationTypes
نقل أنواع العملاء من الجدول القديم إلى أنواع المنظمات الجديدة بأكواد `legacy-{id}`.

### Phase 2: Areas → City Mapping
مطابقة المناطق القديمة مع المدن الموجودة وإنشاء تقارير للمطابقات وغير المطابقات.

### Phase 3: Customers → Organizations + Branches + Accounts
- نقل العملاء كمنظمات (role=client)
- إنشاء فرع رئيسي لكل منظمة
- إنشاء حسابات مستخدمين:
  - Owner (من cstm_manager أو cstm_name)
  - Employees (من Person1/2/3 إذا وُجدوا)
- ربط الهواتف
- إنشاء سجلات Employee للمصادقة

### Phase 4: Company Branches → Vendor Branches
نقل فروع الشركة القديمة تحت organization_id=1 (Biolab).

## الميزات

✅ **آمن ومُختبر**
- Dry-run mode للتجربة بدون كتابة
- Resume support للاستئناف بعد التوقف
- Foreign key validation
- Transaction safety

✅ **تقارير شاملة**
- CSV للمناطق المطابقة/غير المطابقة
- CSV لبيانات الدخول المُنشأة
- Logs مفصّلة

✅ **مرن وقابل للتخصيص**
- إعدادات قابلة للتعديل في `config/legacy_import.php`
- Support for fallback values
- Configurable batch sizes

✅ **حسابات آمنة**
- توليد كلمات مرور عشوائية قوية
- Hashing with bcrypt
- بريد إلكتروني فريد لكل مستخدم

## الإعدادات

في `config/legacy_import.php`:

```php
'fallback_country_id' => 66,      // Egypt
'fallback_state_id'   => 1117,    // Cairo Governorate
'fallback_city_id'    => 24248,   // Cairo
'email_domain'        => 'biolab.local',
'password_length'     => 12,
'default_country_code'=> '+20',
'company_org_id'      => 1,
```

## التقارير المُنشأة

### 1. customers_credentials.csv
```csv
legacy_cstm_id,new_customer_id,employee_id,name,email,password,role
273,1,3,yas,legacy+owner-273@biolab.local,uKW3dLnzomB8,owner
```

### 2. areas_matched.csv
```csv
ar_id,ar_name,ar_name_en,city_id,state_id,country_id
10,Aden,Aden,150195,4960,248
```

### 3. areas_unmatched.csv
```csv
ar_id,ar_name,ar_name_en
1,Al-Mansora,Al-Mansora
```

## الأخطاء الشائعة

### 1. "Cannot add or update a child row: a foreign key constraint fails"
**الحل**: تأكد من تشغيل WorldSeeder أولاً:
```bash
php -d memory_limit=512M artisan db:seed --class=WorldSeeder --force
```

### 2. "Column 'city_id' cannot be null"
**الحل**: تحقق من إعدادات fallback في `config/legacy_import.php`.

### 3. "SQLSTATE[HY000] [2002] Connection refused"
**الحل**: تأكد من إعدادات `.env` لكلا القاعدتين:
- `DB_*` للقاعدة الجديدة
- `LEGACY_DB_*` للقاعدة القديمة

## المرحلة التالية (Part 2)

**نقل المعدات (Equipment)**:
- من `cstm_equipment` → `product_serials`
- ربط المعدات بالمنظمات والعملاء
- نقل تاريخ الصيانة والزيارات

## الأسئلة الشائعة

**س: هل يمكن تشغيل النقل أكثر من مرة؟**
ج: نعم، لكن ستحتاج لتنظيف البيانات أولاً أو استخدام `migrate:fresh`.

**س: ماذا لو انقطع الاتصال أثناء النقل؟**
ج: استخدم `--resume` لاستئناف من آخر نقطة.

**س: كيف أغيّر نطاق البريد الإلكتروني؟**
ج: عدّل `email_domain` في `config/legacy_import.php`.

**س: هل كلمات المرور آمنة؟**
ج: نعم، مُولّدة عشوائياً (12 حرف) ومُشفّرة ببcrypt. يجب إرسالها للعملاء بطريقة آمنة.

---

**آخر تحديث**: 26 أكتوبر 2025
**الحالة**: ✅ مكتمل ومُختبر
**الإصدار**: 1.0

