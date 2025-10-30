<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{

    public function up(): void
    {
        if (Schema::hasTable('organizations')){
            Schema::table('organizations',function (Blueprint $table){
                if (!Schema::hasColumn('organizations','website') && Schema::hasColumn('organizations','name_en')){
                    $table->string('website')->after('name_en')->nullable();
                }
            });
        }

    }


    public function down(): void
    {
        //
    }
};
