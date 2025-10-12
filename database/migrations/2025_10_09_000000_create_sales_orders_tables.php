<?php

use App\Enum\SalesOrderStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->enum('source', ['dashboard','seller']);
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();

            $table->foreignId('seller_id')->nullable()->constrained('sellers')->nullOnDelete();
            $table->foreignId('exhibition_id')->nullable()->constrained('exhibitions')->nullOnDelete();
            $table->foreignId('stocker_id')->nullable()->constrained('stockers')->nullOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained('deliveries')->nullOnDelete();

            $table->enum('status', array_map(fn($c)=>$c->value, SalesOrderStatusEnum::cases()))
                ->default(SalesOrderStatusEnum::NEW->value);
            $table->enum('priority', ['normal','urgent'])->default('normal');
            $table->text('notes')->nullable();
            $table->text('hold_reason')->nullable();
            $table->text('cancel_reason')->nullable();

            // stage timestamps
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('exhibition_assigned_at')->nullable();
            $table->timestamp('store_assigned_at')->nullable();
            $table->timestamp('delivery_assigned_at')->nullable();
            $table->timestamp('out_for_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status','branch_id']);
            $table->index(['delivery_id']);
            $table->index(['created_at']);
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('product_serial_id')->constrained('product_serials');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['product_serial_id'], 'uq_sales_items_serial');
        });

        Schema::create('sales_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->string('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['to_status','occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_events');
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
    }
};


