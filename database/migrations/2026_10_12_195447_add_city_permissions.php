<?php

use App\Enum\PermissionTypesEnum;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * PermissionsSeeder truncates permissions and roles, so it cannot be used to add
 * these three permissions to an already populated database. They are added here
 * and granted to the super admin role, matching what the seeder does on a fresh install.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{name: string, slug_en: string, slug_ar: string}>
     */
    private array $permissions = [
        ['name' => 'city-show', 'slug_en' => 'View Cities', 'slug_ar' => 'عرض المدن'],
        ['name' => 'city-create', 'slug_en' => 'Create City', 'slug_ar' => 'إنشاء مدينة'],
        ['name' => 'city-update', 'slug_en' => 'Update City', 'slug_ar' => 'تعديل مدينة'],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) {
            Permission::query()->updateOrCreate(
                ['name' => $permission['name'], 'guard_name' => 'api'],
                [
                    'slug_en' => $permission['slug_en'],
                    'slug_ar' => $permission['slug_ar'],
                    'type' => PermissionTypesEnum::ALL,
                    'group' => 'cities',
                    'group_label_ar' => 'المدن',
                    'group_label_en' => 'Cities',
                ]
            );
        }

        $superAdmin = Role::query()->where('name', 'super-admin')->where('guard_name', 'api')->first();

        if ($superAdmin !== null) {
            $superAdmin->givePermissionTo(array_column($this->permissions, 'name'));
        }

        Artisan::call('permission:cache-reset');
    }

    public function down(): void
    {
        Permission::query()
            ->whereIn('name', array_column($this->permissions, 'name'))
            ->where('guard_name', 'api')
            ->delete();

        Artisan::call('permission:cache-reset');
    }
};
