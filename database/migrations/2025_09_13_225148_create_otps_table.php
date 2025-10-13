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
        Schema::create('otps', function (Blueprint $table) {
            $table->id();
            
            // Bind to Employee when resolvable
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            
            $table->enum('channel', ['email','whatsapp'])->index();
            $table->string('destination');                    // raw input (for audit)
            $table->string('destination_normalized');         // email lowercase OR phone E.164
            $table->enum('purpose', ['forgot_password','change_password'])->index();
            $table->string('code_hash', 255);

            $table->string('session_token', 64)->unique();    // issued at request, rotated after verify
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('resend_count')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('used_at')->nullable();

            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamps();

            $table->index(['destination_normalized','purpose']);
            $table->index(['employee_id','purpose','channel']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('otps');
    }
};
