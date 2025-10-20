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
        Schema::table('ticket_report_forms', function (Blueprint $table) {
            $table->text('work_summary')->nullable()->after('note');
            $table->json('actions_taken')->nullable()->after('work_summary');
            $table->json('materials_used')->nullable()->after('actions_taken');
            
            $table->boolean('revisit_required')->default(false)->after('materials_used');
            $table->text('revisit_reason')->nullable()->after('revisit_required');
            
            $table->boolean('awaiting_spares')->default(false)->after('revisit_reason');
            $table->json('spares_list')->nullable()->after('awaiting_spares');
            
            $table->string('completion_outcome')->nullable()->after('spares_list');
            $table->tinyInteger('service_rating')->unsigned()->nullable()->after('completion_outcome');
            $table->text('customer_feedback')->nullable()->after('service_rating');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ticket_report_forms', function (Blueprint $table) {
            $table->dropColumn([
                'work_summary',
                'actions_taken',
                'materials_used',
                'revisit_required',
                'revisit_reason',
                'awaiting_spares',
                'spares_list',
                'completion_outcome',
                'service_rating',
                'customer_feedback',
            ]);
        });
    }
};

