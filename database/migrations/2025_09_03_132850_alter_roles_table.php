<?php

use App\Enum\PermissionTypesEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('roles')){
            Schema::table('roles',function (Blueprint $table){
                if (!Schema::hasColumn('roles','is_general') &&
                    Schema::hasColumn('roles','name')
                ){
                    $table->boolean('is_general')->after('name');
                }

                if (!Schema::hasColumn('roles','branch_id') &&
                    Schema::hasColumn('roles','name')
                ){
                    $table->foreignId('branch_id')->nullable()->constrained('branches');
                }

                if (!Schema::hasColumn('roles','type') &&
                    Schema::hasColumn('roles','name')
                ){
                    $table->enum('type',[
                        PermissionTypesEnum::ADMIN->value,
                        PermissionTypesEnum::BRANCH->value,
                        PermissionTypesEnum::ALL->value,
                    ])->after('name');
                }

                if (!Schema::hasColumn('roles','slug_ar') &&
                    Schema::hasColumn('roles','name')
                ){
                    $table->string('slug_ar')->after('name');
                }

                if (!Schema::hasColumn('roles','slug_en') &&
                    Schema::hasColumn('roles','name')
                ){
                    $table->string('slug_en')->after('name');
                }



            });


        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles',function (Blueprint $table) {
            $table->dropColumn(['type', 'slug_ar', 'slug_en']);
        });
    }
};
