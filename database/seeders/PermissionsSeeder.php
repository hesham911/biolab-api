<?php

namespace Database\Seeders;

use App\Enum\PermissionTypesEnum;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            Permission::query()->truncate();
            Role::query()->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

       Permission::query()->insert([
           [
               'name'       => 'user-create',
               'slug_en'    => 'user create',
               'slug_ar'    => 'انشاء معاونين',
               'guard_name' => 'api',
               'type'       => PermissionTypesEnum::ALL
           ],
           [
               'name'       => 'user-show',
               'slug_en'    => 'user show',
               'slug_ar'    => 'عرض معاونين',
               'guard_name' => 'api',
               'type'       => PermissionTypesEnum::ALL
           ],
           [
               'name' => 'user-update',
               'slug_en' => 'user update',
               'slug_ar' => 'تعديل معاونين',
               'guard_name' => 'api',
               'type'   => PermissionTypesEnum::ALL
           ],
           [
               'name' => 'user-delete',
               'slug_en' => 'user delete',
               'slug_ar' => 'حذف معاونين',
               'guard_name' => 'api',
               'type'   => PermissionTypesEnum::ALL
           ],
           [
               'name' => 'user-activate',
               'slug_en' => 'user activate',
               'slug_ar' => 'تفعيل معاونين',
               'guard_name' => 'api',
               'type'   => PermissionTypesEnum::ALL
           ],
       ]);

        Permission::query()->insert([
            [
                'name'       => 'employee-create',
                'slug_en'    => 'employee create',
                'slug_ar'    => 'انشاء موظفين',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name'       => 'employee-show',
                'slug_en'    => 'employee show',
                'slug_ar'    => 'عرض موظفين',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'employee-update',
                'slug_en' => 'employee update',
                'slug_ar' => 'تعديل موظفين',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'employee-delete',
                'slug_en' => 'employee delete',
                'slug_ar' => 'حذف موظفين',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'employee-activate',
                'slug_en' => 'employee activate',
                'slug_ar' => 'تفعيل موظفين',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
        ]);

        Permission::query()->insert([
            [
                'name'       => 'role-create',
                'slug_en'    => 'role create',
                'slug_ar'    => 'انشاء وظائف',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'role-update',
                'slug_en' => 'role update',
                'slug_ar' => 'تعديل وظائف',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
        ]);

        Permission::query()->insert([
            [
                'name'       => 'product-create',
                'slug_en'    => 'product create',
                'slug_ar'    => 'انشاء معدات',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name'       => 'product-show',
                'slug_en'    => 'product show',
                'slug_ar'    => 'عرض معدات',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'product-update',
                'slug_en' => 'product update',
                'slug_ar' => 'تعديل معدات',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'product-delete',
                'slug_en' => 'product delete',
                'slug_ar' => 'حذف معدات',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'product-activate',
                'slug_en' => 'product activate',
                'slug_ar' => 'تفعيل معدات',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
        ]);

        Permission::query()->insert([
            [
                'name'       => 'category-create',
                'slug_en'    => 'category create',
                'slug_ar'    => 'انشاء الأقسام',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name'       => 'category-show',
                'slug_en'    => 'category show',
                'slug_ar'    => 'عرض الأقسام',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'category-update',
                'slug_en' => 'category update',
                'slug_ar' => 'تعديل الأقسام',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'category-delete',
                'slug_en' => 'category delete',
                'slug_ar' => 'حذف الأقسام',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'category-activate',
                'slug_en' => 'category activate',
                'slug_ar' => 'تفعيل الأقسام',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
        ]);

        Permission::query()->insert([
            [
                'name'       => 'branch-create',
                'slug_en'    => 'branch create',
                'slug_ar'    => 'انشاء الفروع',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name'       => 'branch-show',
                'slug_en'    => 'branch show',
                'slug_ar'    => 'عرض الفروع',
                'guard_name' => 'api',
                'type'       => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'branch-update',
                'slug_en' => 'branch update',
                'slug_ar' => 'تعديل الفروع',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],
            [
                'name' => 'branch-delete',
                'slug_en' => 'branch delete',
                'slug_ar' => 'حذف الفروع',
                'guard_name' => 'api',
                'type'   => PermissionTypesEnum::ALL
            ],

        ]);

       $superAdminRole = Role::query()->create([
           'name'       => 'super-admin',
           'slug_en'    => 'super Admin',
           'slug_ar'    => 'سوبر ادمن',
           'guard_name' => 'api',
           'type'       => PermissionTypesEnum::ADMIN,
           'is_general' => true,
        ]);

        $superAdminRole->givePermissionTo(Permission::all());
        $Admin =  User::query()->where('emails','admin@admin.com')->first();
        $Admin->assignRole($superAdminRole->name);
    }
}
