<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixUserBranches extends Command
{
    protected $signature = 'legacy:fix:user-branches 
                            {--dry : Dry-run mode (no changes)}
                            {--user-id= : Fix specific user by legacy user ID}';

    protected $description = 'Fix employee branches based on legacy usr_branch - ensure correct branch mapping';

    public function handle()
    {
        $dry = $this->option('dry');
        $userId = $this->option('user-id');

        if ($dry) {
            $this->warn('⚠️  DRY-RUN MODE - No changes will be made');
        }

        $this->info('🔍 Finding employees with incorrect branches...');
        $this->newLine();

        $companyOrgId = config('legacy_import.company_org_id', 1);

        // Get all legacy user IDs with their branch info
        $legacyUsers = DB::connection('mysql_legacy')
            ->table('users')
            ->whereNotNull('usr_branch')
            ->where('usr_branch', '>', 0)
            ->when($userId, function($q) use ($userId) {
                return $q->where('usr_id', $userId);
            })
            ->select('usr_id', 'usr_branch')
            ->get();

        $this->info("   Found {$legacyUsers->count()} legacy users with branches");

        // Load mapping from legacy_user_ids
        $employeeMap = DB::table('legacy_user_ids')
            ->whereIn('legacy_usr_id', $legacyUsers->pluck('usr_id'))
            ->get()
            ->keyBy('legacy_usr_id');

        $this->info("   Found " . $employeeMap->count() . " employees in migration map");

        $fixed = 0;
        $skipped = 0;
        $errors = 0;
        $issues = [];

        $this->newLine();
        $this->info('🔧 Processing employees...');

        $progressBar = $this->output->createProgressBar($legacyUsers->count());
        $progressBar->start();

        foreach ($legacyUsers as $legacyUser) {
            try {
                $employee = $employeeMap->get($legacyUser->usr_id);
                if (!$employee) {
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                // Get legacy branch info
                $legacyBranch = DB::connection('mysql_legacy')
                    ->table('branches')
                    ->where('br_id', $legacyUser->usr_branch)
                    ->first();

                // Find correct company branch
                $correctBranchId = $this->findCompanyBranch($legacyUser->usr_branch, $legacyBranch);

                if (!$correctBranchId) {
                    $skipped++;
                    $issues[] = [
                        'legacy_user_id' => $legacyUser->usr_id,
                        'legacy_branch_id' => $legacyUser->usr_branch,
                        'employee_type' => $employee->userable_type,
                        'employee_id' => $employee->userable_id,
                        'issue' => 'No company branch found'
                    ];
                    $progressBar->advance();
                    continue;
                }

                // Check current branch assignment
                $currentBranchables = DB::table('branchables')
                    ->where('branchable_type', $employee->userable_type)
                    ->where('branchable_id', $employee->userable_id)
                    ->join('branches', 'branchables.branch_id', '=', 'branches.id')
                    ->select('branchables.*', 'branches.id as branch_id', 'branches.organization_id')
                    ->get();

                // Check if already in correct branch
                $inCorrectBranch = $currentBranchables->contains(function($b) use ($correctBranchId, $companyOrgId) {
                    return $b->branch_id == $correctBranchId && $b->organization_id == $companyOrgId;
                });

                if ($inCorrectBranch) {
                    // Already correct, but check if there are incorrect branches too
                    $incorrectBranches = $currentBranchables->filter(function($b) use ($companyOrgId) {
                        return $b->organization_id != $companyOrgId;
                    });

                    if ($incorrectBranches->isNotEmpty() && !$dry) {
                        // Remove incorrect branches
                        foreach ($incorrectBranches as $incorrect) {
                            DB::table('branchables')
                                ->where('id', $incorrect->id)
                                ->delete();
                        }
                        $fixed++;
                    }
                } else {
                    // Need to fix
                    if (!$dry) {
                        // Remove all existing branch relationships
                        DB::table('branchables')
                            ->where('branchable_type', $employee->userable_type)
                            ->where('branchable_id', $employee->userable_id)
                            ->delete();

                        // Add correct branch relationship
                        $existing = DB::table('branchables')
                            ->where('branch_id', $correctBranchId)
                            ->where('branchable_type', $employee->userable_type)
                            ->where('branchable_id', $employee->userable_id)
                            ->exists();

                        if (!$existing) {
                            DB::table('branchables')->insert([
                                'branch_id' => $correctBranchId,
                                'branchable_type' => $employee->userable_type,
                                'branchable_id' => $employee->userable_id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }

                        // Update current_branch_id for engineers
                        if ($employee->userable_type === 'App\Models\Engineer') {
                            DB::table('engineers')
                                ->where('id', $employee->userable_id)
                                ->update(['current_branch_id' => $correctBranchId]);
                        }
                        // Update branch_id for other models
                        elseif (in_array($employee->userable_type, [
                            'App\Models\Seller',
                            'App\Models\Exhibition',
                            'App\Models\Delivery',
                            'App\Models\Stocker'
                        ])) {
                            $table = $this->getTableName($employee->userable_type);
                            if ($table) {
                                DB::table($table)
                                    ->where('id', $employee->userable_id)
                                    ->update(['branch_id' => $correctBranchId]);
                            }
                        }

                        $fixed++;
                    } else {
                        $fixed++; // Count for dry-run
                    }
                }
            } catch (\Exception $e) {
                $errors++;
                $this->error("   ✗ Error processing legacy user {$legacyUser->usr_id}: {$e->getMessage()}");
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        // Summary
        $this->info('📊 Summary:');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info("   Total legacy users: {$legacyUsers->count()}");
        $this->info("   ✓ Fixed: {$fixed}");
        $this->info("   ⊘ Skipped: {$skipped}");

        if ($errors > 0) {
            $this->warn("   ✗ Errors: {$errors}");
        }

        if (!empty($issues)) {
            $this->newLine();
            $this->warn("   ⚠️  Found " . count($issues) . " issues:");
            foreach (array_slice($issues, 0, 10) as $issue) {
                $this->line("     • Legacy User {$issue['legacy_user_id']} (Branch {$issue['legacy_branch_id']}): {$issue['issue']}");
            }
            if (count($issues) > 10) {
                $this->line("     ... and " . (count($issues) - 10) . " more");
            }
        }

        // Validation
        $this->newLine();
        $this->info('🔍 Validation:');

        $employeesInWrongBranches = DB::table('branchables as b')
            ->join('branches as br', 'b.branch_id', '=', 'br.id')
            ->where('br.organization_id', '!=', $companyOrgId)
            ->whereIn('b.branchable_type', [
                'App\Models\Engineer',
                'App\Models\Seller',
                'App\Models\Exhibition',
                'App\Models\Delivery',
                'App\Models\Stocker'
            ])
            ->count();

        if ($employeesInWrongBranches === 0) {
            $this->info('   ✅ All employees are in correct company branches!');
        } else {
            $this->warn("   ⚠️  {$employeesInWrongBranches} employees still in wrong branches");
        }

        $this->newLine();

        if ($fixed > 0) {
            if ($dry) {
                $this->info("⚠️  DRY-RUN: Would fix {$fixed} employee branch relationships");
            } else {
                $this->info("✅ Successfully fixed {$fixed} employee branch relationships!");
            }
        } else {
            $this->info("ℹ️  No relationships needed fixing");
        }

        return 0;
    }

    protected function findCompanyBranch(int $legacyBranchId, ?object $legacyBranch = null): ?int
    {
        $companyOrgId = config('legacy_import.company_org_id', 1);

        // First: Try to find company branch with same ID
        // Branches are created with same IDs (br_id = id) in LegacyMigrateBranches
        $companyBranch = DB::table('branches')
            ->where('id', $legacyBranchId)
            ->where('organization_id', $companyOrgId)
            ->first();

        if ($companyBranch) {
            return $companyBranch->id;
        }

        // If legacy branch info provided, try to find by city
        if ($legacyBranch) {
            $resolver = app(\App\Services\LegacyImport\VendorBranchResolver::class);
            $cityInfo = $resolver->resolveBranchCity($legacyBranch->br_id);

            if ($cityInfo) {
                $companyBranch = DB::table('branches')
                    ->where('organization_id', $companyOrgId)
                    ->where('city_id', $cityInfo['city_id'])
                    ->where('is_active', true)
                    ->first();

                if ($companyBranch) {
                    return $companyBranch->id;
                }
            }
        }

        // Last resort: should not happen if branches migrated correctly
        return null;
    }

    protected function getTableName(string $modelClass): ?string
    {
        $tableMap = [
            'App\Models\Seller' => 'sellers',
            'App\Models\Exhibition' => 'exhibitions',
            'App\Models\Delivery' => 'deliveries',
            'App\Models\Stocker' => 'stockers',
        ];

        return $tableMap[$modelClass] ?? null;
    }
}

