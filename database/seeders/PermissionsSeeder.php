<?php

namespace Database\Seeders;

use App\Enum\PermissionTypesEnum;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        Permission::query()->truncate();
        Role::query()->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        // ===== الصلاحيات =====
        Permission::query()->insert([
            [
                'name' => 'role-show',
                'slug_en' => 'View Roles',
                'slug_ar' => 'عرض الصلاحيات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'roles',
                'group_label_ar' => 'الصلاحيات',
                'group_label_en' => 'Roles',
            ],
            [
                'name' => 'role-create',
                'slug_en' => 'Create Role',
                'slug_ar' => 'إنشاء صلاحية',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'roles',
                'group_label_ar' => 'الصلاحيات',
                'group_label_en' => 'Roles',
            ],
            [
                'name' => 'role-update',
                'slug_en' => 'Update Role',
                'slug_ar' => 'تعديل صلاحية',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'roles',
                'group_label_ar' => 'الصلاحيات',
                'group_label_en' => 'Roles',
            ],
        ]);

        // ===== المعاونين (Admins) =====
        Permission::query()->insert([
            [
                'name' => 'admin-show',
                'slug_en' => 'View Admins',
                'slug_ar' => 'عرض مستخدمين النظام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ADMIN,
                'group' => 'admins',
                'group_label_ar' => 'مستخدمين النظام',
                'group_label_en' => 'Admins',
            ],
            [
                'name' => 'admin-create',
                'slug_en' => 'Create Admin',
                'slug_ar' => 'إنشاء  مستخدم النظام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ADMIN,
                'group' => 'admins',
                'group_label_ar' => 'مستخدمين النظام',
                'group_label_en' => 'Admins',
            ],
            [
                'name' => 'admin-update',
                'slug_en' => 'Update Admin',
                'slug_ar' => 'تعديل  مستخدم النظام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ADMIN,
                'group' => 'admins',
                'group_label_ar' => 'مستخدمين النظام',
                'group_label_en' => 'Admins',
            ],
            [
                'name' => 'admin-activate',
                'slug_en' => 'Activate/Deactivate Admin',
                'slug_ar' => 'تفعيل/تعطيل مستخدم النظام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ADMIN,
                'group' => 'admins',
                'group_label_ar' => 'مستخدمين النظام',
                'group_label_en' => 'Admins',
            ],
            [
                'name' => 'admin-delete',
                'slug_en' => 'Delete Admin',
                'slug_ar' => 'حذف مستخدم النظام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ADMIN,
                'group' => 'admins',
                'group_label_ar' => 'مستخدمين النظام',
                'group_label_en' => 'Admins',
            ],
        ]);

        // ===== المهندسين =====
        Permission::query()->insert([
            [
                'name' => 'engineer-show',
                'slug_en' => 'View Engineers',
                'slug_ar' => 'عرض المهندسين',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'engineers',
                'group_label_ar' => 'المهندسين',
                'group_label_en' => 'Engineers',
            ],
            [
                'name' => 'engineer-create',
                'slug_en' => 'Create Engineer',
                'slug_ar' => 'إنشاء مهندس',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'engineers',
                'group_label_ar' => 'المهندسين',
                'group_label_en' => 'Engineers',
            ],
            [
                'name' => 'engineer-update',
                'slug_en' => 'Update Engineer',
                'slug_ar' => 'تعديل مهندس',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'engineers',
                'group_label_ar' => 'المهندسين',
                'group_label_en' => 'Engineers',
            ],
            [
                'name' => 'engineer-activate',
                'slug_en' => 'Activate/Deactivate Engineer',
                'slug_ar' => 'تفعيل/تعطيل مهندس',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'engineers',
                'group_label_ar' => 'المهندسين',
                'group_label_en' => 'Engineers',
            ],
            [
                'name' => 'engineer-delete',
                'slug_en' => 'Delete Engineer',
                'slug_ar' => 'حذف مهندس',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'engineers',
                'group_label_ar' => 'المهندسين',
                'group_label_en' => 'Engineers',
            ],
        ]);

        // ===== موظفي التوصيل =====
        Permission::query()->insert([
            [
                'name' => 'delivery-show',
                'slug_en' => 'View Deliveries',
                'slug_ar' => 'عرض موظفي التوصيل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'deliveries',
                'group_label_ar' => 'موظفي التوصيل',
                'group_label_en' => 'Deliveries',
            ],
            [
                'name' => 'delivery-create',
                'slug_en' => 'Create Delivery',
                'slug_ar' => 'إنشاء موظف توصيل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'deliveries',
                'group_label_ar' => 'موظفي التوصيل',
                'group_label_en' => 'Deliveries',
            ],
            [
                'name' => 'delivery-update',
                'slug_en' => 'Update Delivery',
                'slug_ar' => 'تعديل موظف توصيل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'deliveries',
                'group_label_ar' => 'موظفي التوصيل',
                'group_label_en' => 'Deliveries',
            ],
            [
                'name' => 'delivery-activate',
                'slug_en' => 'Activate/Deactivate Delivery',
                'slug_ar' => 'تفعيل/تعطيل موظف توصيل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'deliveries',
                'group_label_ar' => 'موظفي التوصيل',
                'group_label_en' => 'Deliveries',
            ],
            [
                'name' => 'delivery-delete',
                'slug_en' => 'Delete Delivery',
                'slug_ar' => 'حذف موظف توصيل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'deliveries',
                'group_label_ar' => 'موظفي التوصيل',
                'group_label_en' => 'Deliveries',
            ],
        ]);

        // ===== البائعين =====
        Permission::query()->insert([
            [
                'name' => 'seller-show',
                'slug_en' => 'View Sellers',
                'slug_ar' => 'عرض مندوبين المبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sellers',
                'group_label_ar' => 'مندوبين المبيعات',
                'group_label_en' => 'Sellers',
            ],
            [
                'name' => 'seller-create',
                'slug_en' => 'Create Seller',
                'slug_ar' => 'إنشاء بائع',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sellers',
                'group_label_ar' => 'مندوبين المبيعات',
                'group_label_en' => 'Sellers',
            ],
            [
                'name' => 'seller-update',
                'slug_en' => 'Update Seller',
                'slug_ar' => 'تعديل مندوب المبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sellers',
                'group_label_ar' => 'مندوبين المبيعات',
                'group_label_en' => 'Sellers',
            ],
            [
                'name' => 'seller-activate',
                'slug_en' => 'Activate/Deactivate Seller',
                'slug_ar' => 'تفعيل/تعطيل مندوب المبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sellers',
                'group_label_ar' => 'مندوبين المبيعات',
                'group_label_en' => 'Sellers',
            ],
            [
                'name' => 'seller-delete',
                'slug_en' => 'Delete Seller',
                'slug_ar' => 'حذف مندوب المبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sellers',
                'group_label_ar' => 'مندوبين المبيعات',
                'group_label_en' => 'Sellers',
            ],
        ]);

        // ===== المعارض =====
        Permission::query()->insert([
            [
                'name' => 'exhibition-show',
                'slug_en' => 'View Exhibitions',
                'slug_ar' => 'عرض مندوبين المعارض',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'exhibitions',
                'group_label_ar' => 'مندوبين المعارض',
                'group_label_en' => 'Exhibitions',
            ],
            [
                'name' => 'exhibition-create',
                'slug_en' => 'Create Exhibition',
                'slug_ar' => 'إنشاء مندوب المعارض',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'exhibitions',
                'group_label_ar' => 'مندوب المعارض',
                'group_label_en' => 'Exhibitions',
            ],
            [
                'name' => 'exhibition-update',
                'slug_en' => 'Update Exhibition',
                'slug_ar' => 'تعديل مندوب المعارض',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'exhibitions',
                'group_label_ar' => 'مندوبين المعارض',
                'group_label_en' => 'Exhibitions',
            ],
            [
                'name' => 'exhibition-activate',
                'slug_en' => 'Activate/Deactivate Exhibition',
                'slug_ar' => 'تفعيل/تعطيل مندوب المعارض',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'exhibitions',
                'group_label_ar' => 'مندوبين المعارض',
                'group_label_en' => 'Exhibitions',
            ],
            [
                'name' => 'exhibition-delete',
                'slug_en' => 'Delete Exhibition',
                'slug_ar' => 'حذف مندوب المعارض',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'exhibitions',
                'group_label_ar' => 'مندوبين المعارض',
                'group_label_en' => 'Exhibitions',
            ],
        ]);

        // ===== أمناء المخازن =====
        Permission::query()->insert([
            [
                'name' => 'stocker-show',
                'slug_en' => 'View Stockers',
                'slug_ar' => 'عرض مسؤولين المخازن',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'stockers',
                'group_label_ar' => 'مسؤولين المخازن',
                'group_label_en' => 'Stockers',
            ],
            [
                'name' => 'stocker-create',
                'slug_en' => 'Create Stocker',
                'slug_ar' => 'إنشاء مسؤول المخازن',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'stockers',
                'group_label_ar' => 'مسؤولين المخازن',
                'group_label_en' => 'Stockers',
            ],
            [
                'name' => 'stocker-update',
                'slug_en' => 'Update Stocker',
                'slug_ar' => 'تعديل مسؤول المخازن',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'stockers',
                'group_label_ar' => 'مسؤولين المخازن',
                'group_label_en' => 'Stockers',
            ],
            [
                'name' => 'stocker-activate',
                'slug_en' => 'Activate/Deactivate Stocker',
                'slug_ar' => 'تفعيل/تعطيل مسؤول المخازن',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'stockers',
                'group_label_ar' => 'مسؤولين المخازن',
                'group_label_en' => 'Stockers',
            ],
            [
                'name' => 'stocker-delete',
                'slug_en' => 'Delete Stocker',
                'slug_ar' => 'حذف مسؤول المخازن',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'stockers',
                'group_label_ar' => 'مسؤولين المخازن',
                'group_label_en' => 'Stockers',
            ],
        ]);

        // ===== المنتجات =====
        Permission::query()->insert([
            [
                'name' => 'product-show',
                'slug_en' => 'View Products',
                'slug_ar' => 'عرض المعدات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'products',
                'group_label_ar' => 'المعدات',
                'group_label_en' => 'Products',
            ],
            [
                'name' => 'product-create',
                'slug_en' => 'Create Product',
                'slug_ar' => 'إنشاء المعدات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'products',
                'group_label_ar' => 'المعدات',
                'group_label_en' => 'Products',
            ],
            [
                'name' => 'product-update',
                'slug_en' => 'Update Product',
                'slug_ar' => 'تعديل المعدة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'products',
                'group_label_ar' => 'المعدة',
                'group_label_en' => 'Products',
            ],
            [
                'name' => 'product-delete',
                'slug_en' => 'Delete Product',
                'slug_ar' => 'حذف المعدة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'products',
                'group_label_ar' => 'المعدات',
                'group_label_en' => 'Products',
            ],
            [
                'name' => 'product-activate',
                'slug_en' => 'Activate/Deactivate Product',
                'slug_ar' => 'تفعيل/تعطيل المعدة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'products',
                'group_label_ar' => 'المعدات',
                'group_label_en' => 'Products',
            ],
        ]);

        // ===== الجهات المصنعة =====
        Permission::query()->insert([
            [
                'name' => 'manufacturer-show',
                'slug_en' => 'View Manufacturers',
                'slug_ar' => 'عرض الجهات المصنعة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'manufacturers',
                'group_label_ar' => 'الجهات المصنعة',
                'group_label_en' => 'Manufacturers',
            ],
            [
                'name' => 'manufacturer-create',
                'slug_en' => 'Create Manufacturer',
                'slug_ar' => 'إنشاء جهة مصنعة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'manufacturers',
                'group_label_ar' => 'الجهات المصنعة',
                'group_label_en' => 'Manufacturers',
            ],
            [
                'name' => 'manufacturer-update',
                'slug_en' => 'Update Manufacturer',
                'slug_ar' => 'تعديل جهة مصنعة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'manufacturers',
                'group_label_ar' => 'الجهات المصنعة',
                'group_label_en' => 'Manufacturers',
            ],
            [
                'name' => 'manufacturer-activate',
                'slug_en' => 'Activate/Deactivate Manufacturer',
                'slug_ar' => 'تفعيل/تعطيل جهة مصنعة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'manufacturers',
                'group_label_ar' => 'الجهات المصنعة',
                'group_label_en' => 'Manufacturers',
            ],
        ]);

        // ===== السيريالات =====
        Permission::query()->insert([
            [
                'name' => 'serial-show',
                'slug_en' => 'View Serials',
                'slug_ar' => 'عرض السيريالات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'serials',
                'group_label_ar' => 'السيريالات',
                'group_label_en' => 'Serials',
            ],
            [
                'name' => 'serial-create',
                'slug_en' => 'Create Serial',
                'slug_ar' => 'إنشاء سيريال',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'serials',
                'group_label_ar' => 'السيريالات',
                'group_label_en' => 'Serials',
            ],
            [
                'name' => 'serial-update',
                'slug_en' => 'Update Serial',
                'slug_ar' => 'تعديل سيريال',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'serials',
                'group_label_ar' => 'السيريالات',
                'group_label_en' => 'Serials',
            ],
            [
                'name' => 'serial-block',
                'slug_en' => 'Block/Unblock Serial',
                'slug_ar' => 'حظر/إلغاء حظر سيريال',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'serials',
                'group_label_ar' => 'السيريالات',
                'group_label_en' => 'Serials',
            ],
            [
                'name' => 'serial-delete',
                'slug_en' => 'Delete Serial',
                'slug_ar' => 'حذف سيريال',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'serials',
                'group_label_ar' => 'السيريالات',
                'group_label_en' => 'Serials',
            ],
        ]);

        // ===== الفروع =====
        Permission::query()->insert([
            [
                'name' => 'branch-show',
                'slug_en' => 'View Branches',
                'slug_ar' => 'عرض الفروع',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'branches',
                'group_label_ar' => 'الفروع',
                'group_label_en' => 'Branches',
            ],
            [
                'name' => 'branch-create',
                'slug_en' => 'Create Branch',
                'slug_ar' => 'إنشاء فرع',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'branches',
                'group_label_ar' => 'الفروع',
                'group_label_en' => 'Branches',
            ],
            [
                'name' => 'branch-update',
                'slug_en' => 'Update Branch',
                'slug_ar' => 'تعديل فرع',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'branches',
                'group_label_ar' => 'الفروع',
                'group_label_en' => 'Branches',
            ],
            [
                'name' => 'branch-delete',
                'slug_en' => 'Delete Branch',
                'slug_ar' => 'حذف فرع',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'branches',
                'group_label_ar' => 'الفروع',
                'group_label_en' => 'Branches',
            ],
            [
                'name' => 'branch-activate',
                'slug_en' => 'Activate/Deactivate Branch',
                'slug_ar' => 'تفعيل/تعطيل فرع',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'branches',
                'group_label_ar' => 'الفروع',
                'group_label_en' => 'Branches',
            ],
        ]);

        // ===== المنظمات =====
        Permission::query()->insert([
            [
                'name' => 'organization-show',
                'slug_en' => 'View Organizations',
                'slug_ar' => 'عرض العملاء',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organizations',
                'group_label_ar' => 'العملاء',
                'group_label_en' => 'Organizations',
            ],
            [
                'name' => 'organization-create',
                'slug_en' => 'Create Organization',
                'slug_ar' => 'إنشاء العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organizations',
                'group_label_ar' => 'العملاء',
                'group_label_en' => 'Organizations',
            ],
            [
                'name' => 'organization-update',
                'slug_en' => 'Update Organization',
                'slug_ar' => 'تعديل العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organizations',
                'group_label_ar' => 'العملاء',
                'group_label_en' => 'Organizations',
            ],
            [
                'name' => 'organization-activate',
                'slug_en' => 'Activate/Deactivate Organization',
                'slug_ar' => 'تفعيل/تعطيل العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organizations',
                'group_label_ar' => 'العملاء',
                'group_label_en' => 'Organizations',
            ],
            [
                'name' => 'organization-delete',
                'slug_en' => 'Delete Organization',
                'slug_ar' => 'حذف العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organizations',
                'group_label_ar' => 'العملاء',
                'group_label_en' => 'Organizations',
            ],
        ]);

        // ===== أنواع المنظمات =====
        Permission::query()->insert([
            [
                'name' => 'organization-type-show',
                'slug_en' => 'View Organization Types',
                'slug_ar' => 'عرض أنواع العملاء',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organization-types',
                'group_label_ar' => 'أنواع العملاء',
                'group_label_en' => 'Organization Types',
            ],
            [
                'name' => 'organization-type-create',
                'slug_en' => 'Create Organization Type',
                'slug_ar' => 'إنشاء نوع العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organization-types',
                'group_label_ar' => 'أنواع العملاء',
                'group_label_en' => 'Organization Types',
            ],
            [
                'name' => 'organization-type-update',
                'slug_en' => 'Update Organization Type',
                'slug_ar' => 'تعديل نوع العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organization-types',
                'group_label_ar' => 'أنواع العملاء',
                'group_label_en' => 'Organization Types',
            ],
            [
                'name' => 'organization-type-activate',
                'slug_en' => 'Activate/Deactivate Organization Type',
                'slug_ar' => 'تفعيل/تعطيل نوع العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organization-types',
                'group_label_ar' => 'أنواع العملاء',
                'group_label_en' => 'Organization Types',
            ],
            [
                'name' => 'organization-type-delete',
                'slug_en' => 'Delete Organization Type',
                'slug_ar' => 'حذف نوع العميل',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'organization-types',
                'group_label_ar' => 'أنواع العملاء',
                'group_label_en' => 'Organization Types',
            ],
        ]);

        // ===== التذاكر =====
        Permission::query()->insert([
            [
                'name' => 'ticket-show',
                'slug_en' => 'View Tickets',
                'slug_ar' => 'عرض طلبات الصيانه',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'tickets',
                'group_label_ar' => 'طلبات الصيانه',
                'group_label_en' => 'Tickets',
            ],
            [
                'name' => 'ticket-assign',
                'slug_en' => 'Assign Ticket',
                'slug_ar' => 'تعيين طلب الصيانه',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'tickets',
                'group_label_ar' => 'طلبات الصيانه',
                'group_label_en' => 'Tickets',
            ],
            [
                'name' => 'ticket-transfer',
                'slug_en' => 'Transfer Ticket',
                'slug_ar' => 'نقل طلب الصيانه',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'tickets',
                'group_label_ar' => 'طلبات الصيانه',
                'group_label_en' => 'Tickets',
            ],
            [
                'name' => 'ticket-delete',
                'slug_en' => 'Delete Ticket',
                'slug_ar' => 'حذف طلب الصيانه',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'tickets',
                'group_label_ar' => 'طلبات الصيانه',
                'group_label_en' => 'Tickets',
            ],
        ]);

        // ===== التقارير =====
        Permission::query()->insert([
            [
                'name' => 'report-show',
                'slug_en' => 'View Reports maintain',
                'slug_ar' => 'عرض التقارير الصيانه',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'reports',
                'group_label_ar' => 'التقارير',
                'group_label_en' => 'Reports',
            ],
        ]);

        Permission::query()->insert([
            [
                'name' => 'report-show-sales',
                'slug_en' => 'View Reports sales',
                'slug_ar' => 'عرض التقارير المبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'reports',
                'group_label_ar' => 'التقارير',
                'group_label_en' => 'Reports',
            ],
        ]);

        Permission::query()->insert([
            [
                'name' => 'download-report',
                'slug_en' => 'download Reports',
                'slug_ar' => 'تحميل التقارير',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'reports',
                'group_label_ar' => 'التقارير',
                'group_label_en' => 'Reports',
            ],
        ]);

        // ===== تاريخ المعدات =====
        Permission::query()->insert([
            [
                'name' => 'equipment-show',
                'slug_en' => 'View Equipment History',
                'slug_ar' => 'عرض تاريخ المعدات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'equipment',
                'group_label_ar' => 'تاريخ المعدات',
                'group_label_en' => 'Equipment History',
            ],
        ]);

        // ===== خيارات الاستلام =====
        Permission::query()->insert([
            [
                'name' => 'received-by-option-show',
                'slug_en' => 'View Received-By Options',
                'slug_ar' => 'عرض خيارات الاستلام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'received-by-options',
                'group_label_ar' => 'خيارات الاستلام',
                'group_label_en' => 'Received-By Options',
            ],
            [
                'name' => 'received-by-option-create',
                'slug_en' => 'Create Received-By Option',
                'slug_ar' => 'إنشاء خيار استلام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'received-by-options',
                'group_label_ar' => 'خيارات الاستلام',
                'group_label_en' => 'Received-By Options',
            ],
            [
                'name' => 'received-by-option-update',
                'slug_en' => 'Update Received-By Option',
                'slug_ar' => 'تعديل خيار استلام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'received-by-options',
                'group_label_ar' => 'خيارات الاستلام',
                'group_label_en' => 'Received-By Options',
            ],
            [
                'name' => 'received-by-option-delete',
                'slug_en' => 'Delete Received-By Option',
                'slug_ar' => 'حذف خيار استلام',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'received-by-options',
                'group_label_ar' => 'خيارات الاستلام',
                'group_label_en' => 'Received-By Options',
            ],
        ]);

        // ===== السلايدرز =====
        Permission::query()->insert([
            [
                'name' => 'slider-show',
                'slug_en' => 'View Sliders',
                'slug_ar' => 'عرض الاعلانات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sliders',
                'group_label_ar' => 'الاعلانات',
                'group_label_en' => 'Sliders',
            ],
            [
                'name' => 'slider-create',
                'slug_en' => 'Create Slider',
                'slug_ar' => 'إنشاء الاعلان',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sliders',
                'group_label_ar' => 'الاعلانات',
                'group_label_en' => 'Sliders',
            ],
            [
                'name' => 'slider-update',
                'slug_en' => 'Update Slider',
                'slug_ar' => 'تعديل الاعلان',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sliders',
                'group_label_ar' => 'الاعلانات',
                'group_label_en' => 'Sliders',
            ],
            [
                'name' => 'slider-delete',
                'slug_en' => 'Delete Slider',
                'slug_ar' => 'حذف الاعلان',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sliders',
                'group_label_ar' => 'الاعلانات',
                'group_label_en' => 'Sliders',
            ],
            [
                'name' => 'slider-activate',
                'slug_en' => 'Activate/Deactivate Slider',
                'slug_ar' => 'تفعيل/تعطيل الاعلان',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sliders',
                'group_label_ar' => 'الاعلانات',
                'group_label_en' => 'Sliders',
            ],
        ]);

        // ===== طلبات المبيعات =====
        Permission::query()->insert([
            [
                'name' => 'sales-ticket-show',
                'slug_en' => 'View Sales Tickets',
                'slug_ar' => 'عرض طلبات المبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sales-tickets',
                'group_label_ar' => 'طلبات المبيعات',
                'group_label_en' => 'Sales Tickets',
            ],
            [
                'name' => 'sales-ticket-create',
                'slug_en' => 'Create Sales Ticket',
                'slug_ar' => 'إنشاء طلب مبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sales-tickets',
                'group_label_ar' => 'طلبات المبيعات',
                'group_label_en' => 'Sales Tickets',
            ],
            [
                'name' => 'sales-ticket-assign-delivery',
                'slug_en' => 'Assign Delivery to Sales Ticket',
                'slug_ar' => 'تعيين توصيل لطلب مبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sales-tickets',
                'group_label_ar' => 'طلبات المبيعات',
                'group_label_en' => 'Sales Tickets',
            ],
            [
                'name' => 'sales-ticket-delete',
                'slug_en' => 'Delete Sales Ticket',
                'slug_ar' => 'حذف طلب مبيعات',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sales-tickets',
                'group_label_ar' => 'طلبات المبيعات',
                'group_label_en' => 'Sales Tickets',
            ],
        ]);

        // ===== العملاء =====
        Permission::query()->insert([
            [
                'name' => 'customer-show',
                'slug_en' => 'View Customers',
                'slug_ar' => 'عرض مستخدمين العملاء',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'customers',
                'group_label_ar' => 'مستخدمين العملاء',
                'group_label_en' => 'Customers',
            ],
            [
                'name' => 'customer-create',
                'slug_en' => 'Create Customer',
                'slug_ar' => 'إنشاء  مستخدم العملاء',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'customers',
                'group_label_ar' => 'مستخدمين العملاء',
                'group_label_en' => 'Customers',
            ],
            [
                'name' => 'customer-update',
                'slug_en' => 'Update Customer',
                'slug_ar' => 'تعديل  مستخدم العملاء',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'customers',
                'group_label_ar' => ' مستخدمين العملاء',
                'group_label_en' => 'Customers',
            ],
            [
                'name' => 'customer-delete',
                'slug_en' => 'Delete Customer',
                'slug_ar' => 'حذف مستخدم العملاء',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'customers',
                'group_label_ar' => 'مستخدمين العملاء',
                'group_label_en' => 'Customers',
            ],
        ]);

        // ===== المدن =====
        Permission::query()->insert([
            [
                'name' => 'city-show',
                'slug_en' => 'View Cities',
                'slug_ar' => 'عرض المدن',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'cities',
                'group_label_ar' => 'المدن',
                'group_label_en' => 'Cities',
            ],
            [
                'name' => 'city-create',
                'slug_en' => 'Create City',
                'slug_ar' => 'إنشاء مدينة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'cities',
                'group_label_ar' => 'المدن',
                'group_label_en' => 'Cities',
            ],
            [
                'name' => 'city-update',
                'slug_en' => 'Update City',
                'slug_ar' => 'تعديل مدينة',
                'guard_name' => 'api',
                'type' => PermissionTypesEnum::ALL,
                'group' => 'cities',
                'group_label_ar' => 'المدن',
                'group_label_en' => 'Cities',
            ],
        ]);

        // إنشاء دور Super Admin
        $superAdminRole = Role::query()->create([
            'name' => 'super-admin',
            'slug_en' => 'Super Admin',
            'slug_ar' => 'سوبر أدمن',
            'guard_name' => 'api',
            'type' => PermissionTypesEnum::ADMIN,
            'is_general' => true,
        ]);

        // إعطاء كل الصلاحيات لـ Super Admin
        $superAdminRole->givePermissionTo(Permission::all());

        // ربط Super Admin باليوزر الافتراضي
        $admin = User::query()->where('email', 'admin@admin.com')->first();
        if ($admin) {
            $admin->assignRole($superAdminRole->name);
        }
    }
}
