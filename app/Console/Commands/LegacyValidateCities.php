<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\ReportWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyValidateCities extends Command
{
    protected $signature = 'legacy:validate:cities
        {--report-path= : مسار مخصص لملف التقرير}
    ';

    protected $description = 'التحقق من صحة ربط المدن بين فروع العملاء وفروع الشركة';

    public function handle(ReportWriter $report)
    {
        $this->info('فحص ربط المدن...');

        // 1. Get all client branches
        $clientBranches = DB::table('branches as b')
            ->join('organizations as o', 'b.organization_id', '=', 'o.id')
            ->where('o.role', 'client')
            ->select([
                'b.id as branch_id',
                'b.name_ar as branch_name',
                'b.city_id',
                'o.id as org_id',
                'o.name_ar as org_name',
            ])
            ->get();

        // 2. Get all vendor branches
        $vendorBranches = DB::table('branches')
            ->where('organization_id', config('legacy_import.company_org_id', 1))
            ->select(['id', 'name_ar', 'city_id'])
            ->get()
            ->keyBy('city_id');

        // 3. Get all cities
        $cities = DB::table('cities')
            ->where('country_id', config('legacy_import.target_country_id', 248))
            ->select(['id', 'name', 'state_id'])
            ->get()
            ->keyBy('id');

        // 4. Validate each client branch
        $results = [];
        $issues = [];
        $stats = [
            'total' => 0,
            'matched' => 0,
            'unmatched' => 0,
        ];

        foreach ($clientBranches as $branch) {
            $stats['total']++;
            
            $city = $cities[$branch->city_id] ?? null;
            $vendorBranch = $vendorBranches[$branch->city_id] ?? null;

            $status = 'ok';
            $issue = null;

            if (!$city) {
                $status = 'error';
                $issue = 'مدينة غير موجودة';
                $stats['unmatched']++;
            } elseif (!$vendorBranch) {
                $status = 'error';
                $issue = 'لا يوجد فرع شركة في هذه المدينة';
                $stats['unmatched']++;
            } else {
                $stats['matched']++;
            }

            $row = [
                'client_org_id' => $branch->org_id,
                'client_org_name' => $branch->org_name,
                'client_branch_id' => $branch->branch_id,
                'client_branch_name' => $branch->branch_name,
                'city_id' => $branch->city_id,
                'city_name' => $city ? $city->name : 'غير موجود',
                'vendor_branch_id' => $vendorBranch ? $vendorBranch->id : null,
                'vendor_branch_name' => $vendorBranch ? $vendorBranch->name_ar : null,
                'status' => $status,
                'issue' => $issue,
            ];

            $results[] = $row;
            if ($status === 'error') {
                $issues[] = $row;
            }
        }

        // 5. Generate reports
        $reportPath = $this->option('report-path') ?: 'city-validation';
        
        // All results
        $report->csv("{$reportPath}/all_branches.csv", [
            'client_org_id',
            'client_org_name',
            'client_branch_id',
            'client_branch_name',
            'city_id',
            'city_name',
            'vendor_branch_id',
            'vendor_branch_name',
            'status',
            'issue',
        ], $results);

        // Issues only
        if ($issues) {
            $report->csv("{$reportPath}/issues.csv", [
                'client_org_id',
                'client_org_name',
                'client_branch_id',
                'client_branch_name',
                'city_id',
                'city_name',
                'vendor_branch_id',
                'vendor_branch_name',
                'status',
                'issue',
            ], $issues);
        }

        // 6. Output summary
        $this->info('');
        $this->info('=== ملخص النتائج ===');
        $this->info("إجمالي فروع العملاء: {$stats['total']}");
        $this->info("تم مطابقتها: {$stats['matched']}");
        $this->info("غير مطابقة: {$stats['unmatched']}");
        $this->info('');
        
        if ($issues) {
            $this->warn('⚠️ يوجد مشاكل في ربط المدن!');
            $this->info('راجع التقارير في:');
            $this->info("- storage/app/public/import-reports/{$reportPath}/issues.csv");
        } else {
            $this->info('✅ جميع فروع العملاء مربوطة بشكل صحيح مع فروع الشركة.');
        }

        $this->info("التقرير الكامل في: storage/app/public/import-reports/{$reportPath}/all_branches.csv");

        return $issues ? 1 : 0;
    }
}
