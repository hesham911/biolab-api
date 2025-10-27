<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('import_state')){
            Schema::create('import_state', function (Blueprint $table) {
                $table->id();
                $table->string('section'); // e.g., org_types, organizations, areas, branches
                $table->unsignedBigInteger('last_legacy_id')->default(0);
                $table->json('id_map')->nullable(); // optional: legacy->new
                $table->timestamps();

                $table->unique('section');
            });
        }

    }
    public function down(): void {
        Schema::dropIfExists('import_state');
    }
};