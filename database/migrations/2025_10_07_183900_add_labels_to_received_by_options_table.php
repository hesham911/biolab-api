<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('received_by_options', function (Blueprint $table) {
            $table->string('options_en')->nullable()->after('label');
            $table->string('options_ar')->nullable()->after('label_en');
        });
    }

    public function down(): void
    {
        Schema::table('received_by_options', function (Blueprint $table) {
            $table->dropColumn(['options_en', 'options_ar']);
        });
    }
};


