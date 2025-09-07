<?php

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
        Schema::create('phones', function (Blueprint $table) {
            $table->id();
            $table->morphs('phoneable');
            $table->string('number');
            $table->string('country_code', 5)->nullable();
            $table->string('e164', 32)->nullable();
            $table->enum('type', ['mobile','landline','whatsapp','fax','other'])->default('mobile');
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_verified')->default(false);
            $table->timestamp('verified_at')->nullable();

            $table->json('meta')->nullable(); // أي بيانات إضافية (امتداد داخلي، ملاحظات)

            $table->softDeletes();
            $table->unique(['phoneable_type','phoneable_id','e164']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */

    public function down(): void
    {
        Schema::dropIfExists('phones');
    }
};
