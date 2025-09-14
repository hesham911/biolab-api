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
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name_en');
            $table->string('name_ar');
            $table->foreignId('organization_id')
                ->constrained('organizations')
                ->references('id');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->foreignId('country_id')->constrained('countries')->references('id');
            $table->foreignId('state_id')->constrained('states')->references('id');
            $table->foreignId('city_id')->constrained('cities')->references('id');
            $table->boolean('is_active')->default(true);
            $table->text('address_ar');
            $table->text('address_en');

            $table->index('organization_id');
            $table->index(['city_id', 'is_active','state_id']);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
