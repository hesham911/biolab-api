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
        if (Schema::hasTable('permissions')){
            Schema::table('permissions',function (Blueprint $table){
                if (!Schema::hasColumn('permissions','type') &&
                    Schema::hasColumn('permissions','name')
                ){
                    $table->enum('type',[
                        PermissionTypesEnum::ADMIN->value,
                        PermissionTypesEnum::BRANCH->value,
                        PermissionTypesEnum::ALL->value,
                    ])->after('name');
                }

                if (!Schema::hasColumn('permissions','slug_ar') &&
                    Schema::hasColumn('permissions','name')
                ){
                    $table->string('slug_ar')->after('name');
                }

                if (!Schema::hasColumn('permissions','slug_en') &&
                    Schema::hasColumn('permissions','name')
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
        Schema::table('permissions',function (Blueprint $table) {
            $table->dropColumn(['type', 'slug_ar', 'slug_en']);
        });
    }
};
