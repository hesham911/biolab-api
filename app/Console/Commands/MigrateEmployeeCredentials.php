<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Employee;
use App\Models\Engineer;
use App\Models\Exhibition;
use App\Models\Seller;
use App\Models\Stocker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MigrateEmployeeCredentials extends Command
{
    protected $signature = 'employees:migrate-credentials';
    protected $description = 'Migrate existing user credentials to the new employees table.';

    public function handle()
    {
        $this->info('Starting credentials migration...');

        $models = [
            'customer'   => Customer::class,
            'engineer'   => Engineer::class,
            'delivery'   => Delivery::class,
            'exhibition' => Exhibition::class,
            'seller'     => Seller::class,
            'stocker'    => Stocker::class,
        ];

        foreach ($models as $type => $modelClass) {
            $this->migrateModelCredentials($modelClass, $type);
        }

        $this->info('Migration completed successfully!');
    }

    protected function migrateModelCredentials(string $modelClass, string $type)
    {
        $this->info("Migrating {$type} credentials...");
        $migratedCount = 0;
        $errorCount = 0;

        $modelClass::query()->chunkById(100, function ($records) use ($type, &$migratedCount, &$errorCount) {
            foreach ($records as $record) {
                try {
                    // Check if the record has the necessary fields before attempting to create an Employee
                    if (!isset($record->email) || !isset($record->name) || !isset($record->password)) {
                        $this->warn("Skipping {$type} ID {$record->id}: missing required fields");
                        $errorCount++;
                        continue;
                    }

                    DB::transaction(function () use ($record, $type) {
                        Employee::firstOrCreate(
                            ['email' => $record->email],
                            [
                                'name'            => $record->name,
                                'username'        => $record->username ?? $record->email, // Use username if available, else email
                                'password'        => $record->password, // Already hashed
                                'type'            => $type,
                                'is_active'       => $record->is_active ?? true,
                                'employable_type' => $record->getMorphClass(),
                                'employable_id'   => $record->id,
                            ]
                        );
                    });
                    $migratedCount++;
                } catch (\Throwable $e) {
                    $this->error("Error migrating {$type} ID {$record->id}: " . $e->getMessage());
                    $errorCount++;
                }
            }
        });

        $this->info("Completed {$type} migration: {$migratedCount} records migrated, {$errorCount} errors");
    }
}