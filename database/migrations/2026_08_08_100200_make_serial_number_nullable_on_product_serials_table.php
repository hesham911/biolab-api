<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The warehouse must be able to register a physical unit that carries no
 * printed serial number. Each unit is still identified by `product_serials.id`.
 *
 * Raw SQL, matching the project's existing style for nullable changes (the app
 * intentionally does not depend on doctrine/dbal). The UNIQUE index is left in
 * place: MySQL allows any number of NULLs under a unique index, so real serial
 * numbers stay unique while blanks are stored as NULL - never as ''.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_serials') || ! $this->isMySql()) {
            return;
        }

        DB::statement('ALTER TABLE product_serials MODIFY serial_number VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_serials') || ! $this->isMySql()) {
            return;
        }

        // Reverting would make rows without a serial number invalid; MySQL
        // would silently rewrite them to ''. Refuse instead.
        $withoutSerial = DB::table('product_serials')->whereNull('serial_number')->count();

        if ($withoutSerial > 0) {
            throw new RuntimeException(
                "Cannot roll back: {$withoutSerial} product serial(s) have no serial number. ".
                'Assign serial numbers to them before rolling this migration back.'
            );
        }

        DB::statement('ALTER TABLE product_serials MODIFY serial_number VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL');
    }

    private function isMySql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
