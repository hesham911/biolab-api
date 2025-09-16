<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Enum\ProductSerialsStatusEnum;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->references('id');
            $table->string('serial_number')->unique();
            $table->enum('status', [
                ProductSerialsStatusEnum::AVAILABLE->value,
                ProductSerialsStatusEnum::RESERVED->value,
                ProductSerialsStatusEnum::ALLOCATED->value,
                ProductSerialsStatusEnum::SHIPPED->value,
                ProductSerialsStatusEnum::DELIVERED->value,
                ProductSerialsStatusEnum::WORKING->value,
                ProductSerialsStatusEnum::MAINTENANCE->value,
                ProductSerialsStatusEnum::SCRAPPED->value,
            ])->default(ProductSerialsStatusEnum::AVAILABLE->value);

            $table->date('warranty_start_at')->nullable();
            $table->date('warranty_end_at')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_serials');
    }
};
