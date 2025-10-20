<?php

use App\Enum\SignatureRoleEnum;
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
        Schema::create('ticket_report_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_visit_id')->constrained()->onDelete('cascade');
            $table->enum('signed_by_role', [SignatureRoleEnum::ENGINEER->value, SignatureRoleEnum::CUSTOMER->value]);
            $table->string('name')->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();
            
            // Ensure one signature per role per visit
            $table->unique(['ticket_visit_id', 'signed_by_role']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_report_signatures');
    }
};