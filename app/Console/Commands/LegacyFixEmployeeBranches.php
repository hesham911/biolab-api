<?php

namespace App\Console\Commands;

use App\Models\Engineer;
use App\Models\Seller;
use App\Models\Exhibition;
use App\Models\Delivery;
use App\Models\Stocker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixEmployeeBranches extends Command
{
    protected $signature = 'legacy:fix:employee-branches 
                            {--dry : Dry-run mode (no changes)}
                            {--limit= : Limit number of employees to process per type}';

    protected $description = 'Fix employee branches - move from customer branches to company branches (organization_id = 1)';

    public function handle()
    {
        $dry = $this->option('dry');
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        if ($dry) {
            $this->warn('⚠️  DRY-RUN MODE - No changes will be made');
        }

        $this->info('🔍 Finding employees with incorrect branches...');
        $this->newLine();

        $companyOrgId = config('legacy_import.company_org_id', 1);

        // Find branchables that are linked to non-company branches
        $incorrectBranchables = DB::table('branchables as b')
            ->join('branches as br', 'b.branch_id', '=', 'br.id')
            ->where('br.organization_id', '!=', $companyOrgId)
            ->whereIn('b.branchable_type', [
                'App\Models\Engineer',
                'App\Models\Seller',
                'App\Models\Exhibition',
                'App\Models\Delivery',
                'App\Models\Stocker'
            ])
            ->select('b.*', 'br.organization_id', 'br.city_id')
            ->get();

        $totalIncorrect = $incorrectBranchables->count();
        
        $this->info("   Found {$totalIncorrect} incorrect branch relationships");

        if ($totalIncorrect === 0) {
            $this->info('✅ No employees need fixing!');
            return 0;
        }

        $this->newLine();
        
        // Group by type
        $byType = $incorrectBranchables->groupBy('branchable_type');
        
        $this->info('📊 Breakdown by type:');
        foreach ($byType as $type => $items) {
            $modelName = class_basename($type);
            $this->info("   • {$modelName}: {$items->count()}");
        }

        if ($dry) {
            $this->newLine();
            $this->info('This is a DRY-RUN. Run without --dry to apply changes.');
            return 0;
        }

        $this->newLine();
        $this->info('🔧 Processing employees...');

        $fixed = 0;
        $skipped = 0;
        $errors = 0;

        $progressBar = $this->output->createProgressBar($totalIncorrect);
        $progressBar->start();

        foreach ($incorrectBranchables as $branchable) {
            try {
                $newBranchId = $this->findCompanyBranch(
                    $branchable->branch_id,
                    $branchable->city_id ?? null
                );

                if (!$newBranchId) {
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                // Check if correct relationship already exists
                $existingCorrect = DB::table('branchables')
                    ->where('branch_id', $newBranchId)
                    ->where('branchable_type', $branchable->branchable_type)
                    ->where('branchable_id', $branchable->branchable_id)
                    ->exists();

                if ($existingCorrect) {
                    // Just remove the incorrect one
                    DB::table('branchables')
                        ->where('id', $branchable->id)
                        ->delete();
                    $fixed++;
                } else {
                    // Update the incorrect relationship
                    DB::table('branchables')
                        ->where('id', $branchable->id)
                        ->update([
                            'branch_id' => $newBranchId,
                            'updated_at' => now(),
                        ]);

                    // Update current_branch_id for engineers
                    if ($branchable->branchable_type === 'App\Models\Engineer') {
                        // Verify engineer exists before updating
                        $engineerExists = DB::table('engineers')
                            ->where('id', $branchable->branchable_id)
                            ->exists();
                        
                        if ($engineerExists) {
                            DB::table('engineers')
                                ->where('id', $branchable->branchable_id)
                                ->update(['current_branch_id' => $newBranchId]);
                        }
                    }
                    // Update branch_id for other role models
                    elseif ($this->hasBranchIdField($branchable->branchable_type)) {
                        $table = $this->getTableName($branchable->branchable_type);
                        if ($table) {
                            // Verify record exists before updating
                            $recordExists = DB::table($table)
                                ->where('id', $branchable->branchable_id)
                                ->exists();
                            
                            if ($recordExists) {
                                DB::table($table)
                                    ->where('id', $branchable->branchable_id)
                                    ->update(['branch_id' => $newBranchId]);
                            }
                        }
                    }

                    $fixed++;
                }
            } catch (\Exception $e) {
                $errors++;
                $this->error("   ✗ Error processing branchable ID {$branchable->id} (Type: {$branchable->branchable_type}, Model ID: {$branchable->branchable_id}): {$e->getMessage()}");
                if ($this->option('verbose')) {
                    $this->line("     Stack trace:");
                    $this->line("     " . $e->getTraceAsString());
                }
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        // Summary
        $this->info('📊 Summary:');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info("   Total incorrect relationships: {$totalIncorrect}");
        $this->info("   ✓ Fixed: {$fixed}");
        $this->info("   ⊘ Skipped (no company branch found): {$skipped}");
        
        if ($errors > 0) {
            $this->newLine();
            $this->warn("   ✗ Errors: {$errors}");
            $this->warn("   Run with --verbose to see detailed error messages");
        }

        // Validation
        $this->newLine();
        $this->info('🔍 Validation:');
        
        $remaining = DB::table('branchables as b')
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

        if ($remaining === 0) {
            $this->info('   ✅ All employees are now linked to company branches!');
        } else {
            $this->warn("   ⚠️  {$remaining} relationships still need fixing");
        }

        $this->newLine();
        
        if ($fixed > 0) {
            $this->info("✅ Successfully fixed {$fixed} employee branch relationships!");
        } else {
            $this->info("ℹ️  No relationships were fixed");
        }

        return 0;
    }

    protected function findCompanyBranch(int $oldBranchId, ?int $cityId = null): ?int
    {
        $companyOrgId = config('legacy_import.company_org_id', 1);

        // First, try to find company branch with same ID (in case ID was preserved)
        $companyBranch = DB::table('branches')
            ->where('id', $oldBranchId)
            ->where('organization_id', $companyOrgId)
            ->first();

        if ($companyBranch) {
            return $companyBranch->id;
        }

        // Try to find by city if provided
        if ($cityId) {
            $companyBranch = DB::table('branches')
                ->where('organization_id', $companyOrgId)
                ->where('city_id', $cityId)
                ->where('is_active', true)
                ->first();

            if ($companyBranch) {
                return $companyBranch->id;
            }
        }

        // Try to find by legacy branch info
        $legacyBranch = DB::connection('mysql_legacy')
            ->table('branches')
            ->where('br_id', $oldBranchId)
            ->first();

        if ($legacyBranch) {
            // Use VendorBranchResolver to find matching city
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

        // Last resort: get first company branch
        $companyBranch = DB::table('branches')
            ->where('organization_id', $companyOrgId)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        return $companyBranch ? $companyBranch->id : null;
    }

    protected function hasBranchIdField(string $modelClass): bool
    {
        $modelsWithBranchId = [
            'App\Models\Seller',
            'App\Models\Exhibition',
            'App\Models\Delivery',
            'App\Models\Stocker',
        ];

        return in_array($modelClass, $modelsWithBranchId);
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

