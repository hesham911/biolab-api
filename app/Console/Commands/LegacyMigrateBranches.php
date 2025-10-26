<?php

namespace App\Console\Commands;

use App\Models\Branch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyMigrateBranches extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'legacy:migrate:branches
                {--dry : Dry-run (لا يكتب في قاعدة البيانات الجديدة)}
                {--limit= : حد أقصى لكل قسم}
            ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'نقل الفروع من النظام القديم إلى النظام الجديد';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dry = $this->option('dry');
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;

        if ($dry) {
            $this->info('🔍 Running in DRY-RUN mode. No data will be written.');
        } else {
            $this->warn('⚠️  Running in WRITE mode. Data will be inserted into the database.');
        }

        $this->newLine();

        // Get branches from legacy database
        $query = DB::connection('mysql_legacy')
            ->table('branches')
            ->orderBy('br_id');

        if ($limit) {
            $query->limit($limit);
        }

        $branches = $query->get();
        $imported = 0;

        foreach ($branches as $branch) {
            if (!$dry) {
                // Get city info from config
                $cityInfo = config('legacy_import.branch_city_map.' . $branch->br_id, [
                    'city_id' => config('legacy_import.fallback_city_id'),
                    'state_id' => config('legacy_import.fallback_state_id'),
                    'country_id' => config('legacy_import.target_country_id'),
                ]);

                Branch::create([
                    'id' => $branch->br_id,
                    'name_ar' => $branch->br_name,
                    'name_en' => $branch->br_name_en ?? $branch->br_name,
                    'description_ar' => $branch->br_desc,
                    'description_en' => $branch->br_desc,
                    'address_ar' => $branch->br_desc,
                    'address_en' => $branch->br_desc,
                    'latitude' => null,
                    'longitude' => null,
                    'country_id' => $cityInfo['country_id'] ?? config('legacy_import.target_country_id'),
                    'state_id' => $cityInfo['state_id'] ?? config('legacy_import.fallback_state_id'),
                    'city_id' => $cityInfo['city_id'] ?? config('legacy_import.fallback_city_id'),
                    'organization_id' => config('legacy_import.company_org_id'),
                    'is_active' => true,
                ]);
                $imported++;
            }
        }

        $this->info("  ✓ Imported branches: {$imported}");
        $this->newLine();
        $this->info('✅ Done.');
    }
}
