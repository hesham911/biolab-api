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
        Schema::table('ticket_visits', function (Blueprint $table) {
            // Modify source enum to include 'revisit'
            $table->enum('source', ['client_request', 'periodic', 'revisit'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ticket_visits', function (Blueprint $table) {
            $table->enum('source', ['client_request', 'periodic'])->change();
        });
    }
};

