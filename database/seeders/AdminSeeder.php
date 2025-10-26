<?php

namespace Database\Seeders;

use App\Enum\PermissionTypesEnum;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            User::query()->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        // Create user 1: Ahmed Farooq
        $user1 = User::query()->create([
            'id' => 1,
            'username' => 'afarooq',
            'name' => 'Ahmed Farooq',
            'email' => 'afarooq@biolab.local',
            'password' => '$2y$10$SjWBSOeycH5YeXdTDDBwDO6Oeop7.5k1dAACklNl8uD2604Vnre6W',
            'type' => 'super-admin',
            'is_active' => true,
        ]);

        // Create user 2: Ali
        $user2 = User::query()->create([
            'id' => 2,
            'username' => 'Ali',
            'name' => 'Ali',
            'email' => 'Ali@biolab.local',
            'password' => '$2y$10$rxzchJfzOnsNhBOIKHtDv.6g/ZDxQ0.pDswRsyWSO9Bki8BHDZKEG',
            'type' => 'super-admin',
            'is_active' => true,
        ]);

        $user3 = User::query()->create([
            'id' => 2,
            'username' => 'super-admin',
            'name' => 'admin',
            'email' => 'admin@admin.com',
            'password' => bcrypt('password'),
            'type' => 'super-admin',
            'is_active' => true,
        ]);

        // Assign super-admin role
        $superAdminRole = Role::where('name', 'super-admin')->first();
        if ($superAdminRole) {
            $user1->assignRole($superAdminRole);
            $user2->assignRole($superAdminRole);
            $user3->assignRole($superAdminRole);
        }
    }
}
