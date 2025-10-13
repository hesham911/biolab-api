<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1) Add employee_id if missing
        if (!Schema::hasColumn('otps', 'employee_id')) {
            Schema::table('otps', function (Blueprint $table) {
                $table->foreignId('employee_id')->nullable()->after('id')->constrained('employees')->nullOnDelete();
            });
        }

        // 2) Add destination_normalized if missing
        if (!Schema::hasColumn('otps', 'destination_normalized')) {
            Schema::table('otps', function (Blueprint $table) {
                $table->string('destination_normalized')->after('destination')->nullable();
            });
            
            // Backfill normalized destinations
            DB::table('otps')->whereNull('destination_normalized')->chunkById(100, function ($otps) {
                foreach ($otps as $otp) {
                    $normalized = $otp->channel === 'email' 
                        ? mb_strtolower(trim($otp->destination))
                        : $otp->destination; // phones should already be E.164 or will be fixed
                    
                    DB::table('otps')->where('id', $otp->id)->update([
                        'destination_normalized' => $normalized
                    ]);
                }
            });

            Schema::table('otps', function (Blueprint $table) {
                $table->string('destination_normalized')->nullable(false)->change();
            });
        }

        // 3) Backfill session_token if null
        DB::table('otps')->whereNull('session_token')->chunkById(100, function ($otps) {
            foreach ($otps as $otp) {
                DB::table('otps')->where('id', $otp->id)->update([
                    'session_token' => Str::random(64)
                ]);
            }
        });

        // 4) Data migration: map old purpose values
        DB::table('otps')->where('purpose', 'reset')->update(['purpose' => 'forgot_password']);
        DB::table('otps')->where('purpose', 'update')->update(['purpose' => 'change_password']);
        
        // Delete login-related OTPs
        DB::table('otps')->where('purpose', 'login')->delete();

        // 5) Convert channel and purpose to enums
        DB::statement("ALTER TABLE otps MODIFY COLUMN channel ENUM('email','whatsapp') NOT NULL");
        DB::statement("ALTER TABLE otps MODIFY COLUMN purpose ENUM('forgot_password','change_password') NOT NULL");

        // 6) Ensure session_token is NOT NULL and unique
        // Check if unique constraint exists first
        if (!$this->indexExists('otps', 'otps_session_token_unique')) {
            Schema::table('otps', function (Blueprint $table) {
                $table->string('session_token', 64)->nullable(false)->unique()->change();
            });
        } else {
            // Just make it NOT NULL if unique already exists
            DB::statement("ALTER TABLE otps MODIFY COLUMN session_token VARCHAR(64) NOT NULL");
        }

        // 7) Drop old morphs if present
        if (Schema::hasColumn('otps', 'otpable_type')) {
            Schema::table('otps', function (Blueprint $table) {
                $table->dropIndex(['otpable_type', 'otpable_id']);
                $table->dropColumn(['otpable_type', 'otpable_id']);
            });
        }

        // 8) Add new indexes
        Schema::table('otps', function (Blueprint $table) {
            if (!$this->indexExists('otps', 'otps_channel_index')) {
                $table->index('channel');
            }
            if (!$this->indexExists('otps', 'otps_purpose_index')) {
                $table->index('purpose');
            }
            if (!$this->indexExists('otps', 'otps_expires_at_index')) {
                $table->index('expires_at');
            }
            if (!$this->indexExists('otps', 'otps_destination_normalized_purpose_index')) {
                $table->index(['destination_normalized','purpose']);
            }
            if (!$this->indexExists('otps', 'otps_employee_id_purpose_channel_index')) {
                $table->index(['employee_id','purpose','channel']);
            }
        });

        // 9) Drop old indexes if they exist
        Schema::table('otps', function (Blueprint $table) {
            if ($this->indexExists('otps', 'otps_destination_purpose_index')) {
                $table->dropIndex('otps_destination_purpose_index');
            }
            if ($this->indexExists('otps', 'otps_channel_purpose_index')) {
                $table->dropIndex('otps_channel_purpose_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration is not reversible due to data loss (deleted login OTPs)
        // If you need to rollback, restore from backup
    }

    private function indexExists(string $table, string $index): bool
    {
        $indexes = DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$index]);
        return !empty($indexes);
    }
};

