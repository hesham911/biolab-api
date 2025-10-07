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
        Schema::rename('checklist_options', 'received_by_options');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::rename('received_by_options', 'checklist_options');
    }
};