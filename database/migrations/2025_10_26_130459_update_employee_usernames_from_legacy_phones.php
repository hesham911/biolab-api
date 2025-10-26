<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Drop unique constraint if exists
        try {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropUnique('employees_username_unique');
            });
        } catch (\Exception $e) {
            // Ignore if index doesn't exist
        }

        // 2. Get legacy customer phones and current usernames
        $legacyCustomers = DB::connection('mysql_legacy')
            ->table('customers')
            ->select('cstm_id', 'cstm_name', 'cstm_phone', 'cstm_phone2', 'cstm_phone3')
            ->get();

        // 3. Get all current usernames (case-insensitive)
        $existingUsernames = DB::table('employees')
            ->where('type', '!=', 'customer')
            ->pluck('username')
            ->map(function ($username) {
                return strtolower($username);
            })
            ->flip()
            ->toArray();

        // 4. Update employee usernames and track changes
        foreach ($legacyCustomers as $customer) {
            $baseUsername = $customer->cstm_phone;
            
            // Get all employees for this customer
            $employees = DB::table('employees')
                ->join('customers', 'employees.employable_id', '=', 'customers.id')
                ->where('employees.employable_type', 'App\\Models\\Customer')
                ->where('customers.legacy_cstm_id', $customer->cstm_id)
                ->select('employees.id', 'employees.username', 'employees.email')
                ->get();

            // Update each employee with a unique username
            foreach ($employees as $index => $employee) {
                $counter = 0;
                do {
                    $employeeUsername = $index === 0 && $counter === 0 ? $baseUsername : $baseUsername . ($counter + 1);
                    $counter++;
                } while (isset($existingUsernames[strtolower($employeeUsername)]));
                
                $existingUsernames[strtolower($employeeUsername)] = true;

                // Record the change if username is different
                if ($employee->username !== $employeeUsername) {
                    DB::table('username_changes')->insert([
                        'legacy_cstm_id' => $customer->cstm_id,
                        'old_username' => $employee->username,
                        'new_username' => $employeeUsername,
                        'old_cstm_name' => $customer->cstm_name,
                        'old_cstm_phone' => $customer->cstm_phone,
                        'old_cstm_phone2' => $customer->cstm_phone2,
                        'old_cstm_phone3' => $customer->cstm_phone3,
                        'new_email' => $employee->email,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                // Update the username
                DB::table('employees')
                    ->where('id', $employee->id)
                    ->update([
                        'username' => $employeeUsername
                    ]);
            }
        }

        // 5. Add unique constraint back
        Schema::table('employees', function (Blueprint $table) {
            $table->unique('username', 'employees_username_unique');
        });

        // 6. Generate report
        $changes = DB::table('username_changes')
            ->orderBy('legacy_cstm_id')
            ->get();

        $report = [];
        $report[] = ['Legacy ID', 'Customer Name', 'Old Username', 'New Username', 'Phone', 'Phone2', 'Phone3', 'New Email'];
        foreach ($changes as $change) {
            $report[] = [
                $change->legacy_cstm_id,
                $change->old_cstm_name,
                $change->old_username,
                $change->new_username,
                $change->old_cstm_phone,
                $change->old_cstm_phone2,
                $change->old_cstm_phone3,
                $change->new_email,
            ];
        }

        // Save report
        if (!empty($report)) {
            $csv = fopen(storage_path('app/public/import-reports/username_changes.csv'), 'w');
            foreach ($report as $row) {
                fputcsv($csv, $row);
            }
            fclose($csv);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Drop unique constraint
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique('employees_username_unique');
        });

        // 2. Reset usernames to email values
        DB::table('employees')
            ->join('customers', 'employees.employable_id', '=', 'customers.id')
            ->where('employees.employable_type', 'App\\Models\\Customer')
            ->whereNotNull('customers.legacy_cstm_id')
            ->update([
                'employees.username' => DB::raw('employees.email')
            ]);

        // 3. Add unique constraint back
        Schema::table('employees', function (Blueprint $table) {
            $table->unique('username', 'employees_username_unique');
        });
    }
};
