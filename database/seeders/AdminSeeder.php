<?php

namespace Database\Seeders;

use App\Enum\PermissionTypesEnum;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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

       User::query()->create([
           'emails' => 'admin@admin.com',
           'password' => bcrypt('password'),
           'name' => 'Super Admin'
       ]);
    }
}
