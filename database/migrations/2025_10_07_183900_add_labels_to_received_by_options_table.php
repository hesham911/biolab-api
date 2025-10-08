<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('received_by_options')){
            Schema::table('received_by_options', function (Blueprint $table) {
                if (!Schema::hasColumn('received_by_options','options_en')){
                    $table->string('options_en')->nullable();
                }
                if (!Schema::hasColumn('received_by_options','options_ar')){
                    $table->string('options_ar')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('received_by_options', function (Blueprint $table) {
            $table->dropColumn(['options_en', 'options_ar']);
        });
    }
};


