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
        if (Schema::hasTable('otps') && !Schema::hasColumn('otps', 'user_id')) {
            Schema::table('otps', function (Blueprint $table) {
                $table->foreignId('user_id')
                    ->nullable()
                    ->after('employee_id')
                    ->constrained('users')
                    ->nullOnDelete();

                // Helpful index for dashboard user OTP flows
                $table->index(['user_id', 'purpose', 'channel'], 'otps_user_id_purpose_channel_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('otps') && Schema::hasColumn('otps', 'user_id')) {
            Schema::table('otps', function (Blueprint $table) {
                if ($this->indexExists('otps', 'otps_user_id_purpose_channel_index')) {
                    $table->dropIndex('otps_user_id_purpose_channel_index');
                }
                $table->dropConstrainedForeignId('user_id');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $connection = Schema::getConnection();
        $schemaManager = $connection->getDoctrineSchemaManager();
        $doctrineTable = $schemaManager->listTableDetails($connection->getTablePrefix() . $table);
        return $doctrineTable->hasIndex($index);
    }
};


