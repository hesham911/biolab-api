<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\ReportWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyPreflightCustomers extends Command
{
    protected $signature = 'legacy:preflight:customers
        {--fail-on-mismatch : Abort if any customers are missing}
    ';

    protected $description = 'Verify all legacy customers exist before migration';

    public function handle(ReportWriter $report): int
    {
        $this->info('🔍 Checking legacy customers coverage...');
        $this->newLine();

        // Get all legacy customer IDs
        $legacyCustomers = DB::connection('mysql_legacy')
            ->table('customers')
            ->orderBy('cstm_id')
            ->get(['cstm_id', 'cstm_name', 'cstm_type']);

        $legacyIds = $legacyCustomers->pluck('cstm_id')->toArray();
        $legacyCount = count($legacyIds);

        // Get all imported organizations with legacy_cstm_id
        $importedOrgs = DB::table('organizations')
            ->whereNotNull('legacy_cstm_id')
            ->pluck('legacy_cstm_id')
            ->toArray();

        $importedCount = count($importedOrgs);

        // Find missing customers
        $missing = array_diff($legacyIds, $importedOrgs);
        $missingCount = count($missing);

        // Display summary
        $this->info("📊 Summary:");
        $this->info("  • Legacy customers: {$legacyCount}");
        $this->info("  • Imported organizations: {$importedCount}");
        
        if ($missingCount > 0) {
            $this->warn("  ⚠️  Missing: {$missingCount} customers");
            $this->newLine();

            // Generate detailed report
            $missingRows = [];
            foreach ($missing as $cstmId) {
                $legacyCustomer = $legacyCustomers->firstWhere('cstm_id', $cstmId);
                $missingRows[] = [
                    'cstm_id' => $cstmId,
                    'cstm_name' => $legacyCustomer->cstm_name ?? '',
                    'cstm_type' => $legacyCustomer->cstm_type ?? '',
                ];
            }

            $report->csv('preflight_missing_customers.csv', [
                'cstm_id',
                'cstm_name',
                'cstm_type',
            ], $missingRows);

            $this->warn("Missing customers report: storage/app/public/import-reports/preflight_missing_customers.csv");
            
            if ($this->option('fail-on-mismatch')) {
                $this->error('❌ Migration aborted due to missing customers');
                return 1;
            }
        } else {
            $this->info('  ✅ All customers imported!');
        }

        $this->newLine();
        return 0;
    }
}

