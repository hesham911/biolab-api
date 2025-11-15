<?php
// app/Services/LegacyImport/Part1Importer.php
namespace App\Services\LegacyImport;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\OutputInterface;

class Part1Importer
{
    public function __construct(
        protected Readers\TypeCustomerReader $typeReader,
        protected Writers\OrgTypeWriter $orgTypeWriter,
        protected Readers\CustomersReader $customersReader,
        protected Transformers\OrganizationTransformer $orgTransformer,
        protected Writers\OrganizationWriter $orgWriter,
        protected Readers\AreasBranchReader $areasReader,
        protected Transformers\CityResolver $cityResolver,
        protected Readers\BranchesReader $branchesReader,
        protected Transformers\CompanyBranchTransformer $branchTransformer,
        protected Writers\BranchWriter $branchWriter,
        protected Writers\AccountWriter $accountWriter,
        protected StateStore $state,
        protected ReportWriter $report,
    ) {}

    public function run(array $opts, OutputInterface $out): void
    {
        $dry = $opts['dry'] ?? false;
        $limit = $opts['limit'] ?? null;
        $companyOrgId = $opts['company_org_id'] ?? config('legacy_import.company_org_id');

        if (!$dry) {
            $out->writeln('<comment>⚠️  Running in WRITE mode. Data will be inserted into the database.</comment>');
        } else {
            $out->writeln('<info>🔍 Running in DRY-RUN mode. No data will be written.</info>');
        }

        $out->writeln('');
        $out->writeln('<info>=== Phase 1: TypeCustomer → OrganizationTypes</info>');
        $this->importOrgTypes($dry, $limit, $out);

        $out->writeln('');
        $out->writeln('<info>=== Phase 2: Areas → City Mapping</info>');
        $areasMap = $this->processAreas($limit, $out);

        $out->writeln('');
        $out->writeln('<info>=== Phase 3: Customers → Organizations + Head Branch + Accounts</info>');
        $this->importOrganizations($dry, $limit, $areasMap, $out);

        $out->writeln('');
        $out->writeln('<info>=== Phase 3.5: Ensure All Organizations Have Head Branches</info>');
        $this->ensureAllOrganizationsHaveBranches($dry, $out);

        $out->writeln('');
        $out->writeln('<info>=== Phase 4: Company Branches → Branches (vendor)</info>');
        $this->importCompanyBranches($companyOrgId, $dry, $limit, $out);

        $out->writeln('');
        $out->writeln('<info>✅ Done. Reports in storage/app/import-reports</info>');
        $out->writeln('<comment>Note: biolab_branch_id is now set automatically during Phase 3 (head branch creation)</comment>');
    }

    protected function importOrgTypes(bool $dry, ?int $limit, OutputInterface $out): void
    {
        $count = 0;
        $this->typeReader->chunk(function($rows) use (&$count, $dry, $out){
            foreach ($rows as $r) {
                $payload = [
                    'name_ar'    => $r['type_name'] ?? '',
                    'name_en'    => $r['type_name'] ?? '',
                    'role_scope' => 'client',
                    'code'       => 'legacy-'.$r['type_id'],
                    'is_active'  => 1,
                ];
                if (!$dry) {
                    $this->orgTypeWriter->upsertByCode($payload['code'], $payload);
                }
                $count++;
            }
        }, $limit);
        $out->writeln("  ✓ Imported/checked org types: {$count}");
    }

    protected function processAreas(?int $limit, OutputInterface $out): array
    {
        $matched = [];
        $unmatched = [];
        $areasMap = []; // ar_id => ['city_id' => x, 'state_id' => y, 'country_id' => z, 'legacy_branch_id' => b]
        $stats = [
            'total' => 0,
            'by_source' => [],
            'by_branch' => [],
        ];

        $this->areasReader->chunk(function($rows) use (&$matched, &$unmatched, &$areasMap, &$stats) {
            foreach ($rows as $r) {
                $stats['total']++;
                
                $res = $this->cityResolver->resolve(
                    $r['ar_name'] ?? '', 
                    $r['ar_name_en'] ?? '',
                    $r['ar_branch'] ?? null,
                    $r['ar_id'] ?? null
                );
                
                // Track resolution source
                $source = $res['resolution_source'] ?? 'unknown';
                $stats['by_source'][$source] = ($stats['by_source'][$source] ?? 0) + 1;
                
                // Track by branch
                $branchId = $r['ar_branch'] ?? 'unknown';
                if (!isset($stats['by_branch'][$branchId])) {
                    $stats['by_branch'][$branchId] = [
                        'total' => 0,
                        'matched' => 0,
                        'unmatched' => 0,
                    ];
                }
                $stats['by_branch'][$branchId]['total']++;
                
                if (isset($res['city_id'])) {
                    $matched[] = [
                        $r['ar_id'],                    // Area ID
                        $r['ar_name'],                  // Area Name (AR)
                        $r['ar_name_en'],               // Area Name (EN)
                        $r['ar_branch'],                // Branch ID
                        $res['city_id'],                // City ID
                        $res['state_id'],               // State ID
                        $res['country_id'],             // Country ID
                        $res['name'] ?? '',             // City Name
                        $res['resolution_source'],      // How it was resolved
                    ];
                    
                    $areasMap[(int)$r['ar_id']] = array_merge($res, [
                        'legacy_branch_id' => $r['ar_branch'],
                        'area_name_ar' => $r['ar_name'],
                        'area_name_en' => $r['ar_name_en'],
                    ]);
                    
                    $stats['by_branch'][$branchId]['matched']++;
                } else {
                    $unmatched[] = [
                        $r['ar_id'],
                        $r['ar_name'],
                        $r['ar_name_en'],
                        $r['ar_branch'],
                    ];
                    $stats['by_branch'][$branchId]['unmatched']++;
                }
            }
        }, $limit);

        // Generate detailed reports
        $this->report->csv('areas_matched.csv', [
            'ar_id',
            'ar_name',
            'ar_name_en',
            'ar_branch',
            'city_id',
            'state_id',
            'country_id',
            'city_name',
            'resolution_source',
        ], $matched);
        
        $this->report->csv('areas_unmatched.csv', [
            'ar_id',
            'ar_name',
            'ar_name_en',
            'ar_branch',
        ], $unmatched);

        // Generate stats report
        $statsReport = [
            ['Total Areas', $stats['total']],
            ['', ''],
            ['Resolution Sources:', ''],
        ];
        foreach ($stats['by_source'] as $source => $count) {
            $statsReport[] = [$source, $count];
        }
        $statsReport[] = ['', ''];
        $statsReport[] = ['By Branch:', ''];
        foreach ($stats['by_branch'] as $branchId => $branchStats) {
            $statsReport[] = [
                "Branch {$branchId}",
                "Total: {$branchStats['total']}, Matched: {$branchStats['matched']}, Unmatched: {$branchStats['unmatched']}"
            ];
        }
        $this->report->csv('areas_stats.csv', ['Metric', 'Value'], $statsReport);

        // Output summary
        $out->writeln("  ✓ Areas processed: {$stats['total']}");
        $out->writeln("  ✓ Matched: " . count($matched) . ", Unmatched: " . count($unmatched));
        $out->writeln("  ✓ Resolution sources:");
        foreach ($stats['by_source'] as $source => $count) {
            $out->writeln("    - {$source}: {$count}");
        }

        return $areasMap;
    }

    protected function importOrganizations(bool $dry, ?int $limit, array $areasMap, OutputInterface $out): void
    {
        $count = 0;
        $orgMap = []; // legacy_cstm_id => new_org_id
        $allCredentials = [];

        $this->customersReader->chunk(function($rows) use (&$count, &$orgMap, &$allCredentials, $dry, $areasMap) {
            foreach ($rows as $r) {
                // 1. Create organization
                $org = $this->orgTransformer->fromCustomerRow($r);
                $newOrg = $dry ? (object)['id' => null] : $this->orgWriter->create($org);
                $orgId = $dry ? null : $newOrg->id;

                // 2. Create head branch
                $head = $this->orgTransformer->headBranchPayload($r, $orgId, $areasMap);
                $headBranch = $dry ? (object)['id' => null] : $this->orgWriter->createHeadBranch($head);
                $headBranchId = $dry ? null : $headBranch->id;

                // 3. Create customer accounts (owner + employees)
                if (!$dry && $orgId && $headBranchId) {
                    $result = $this->accountWriter->createCustomerAccounts($r, $orgId, $headBranchId, $areasMap);
                    $allCredentials = array_merge($allCredentials, $result['credentials']);
                    $orgMap[(int)$r['cstm_id']] = $orgId;
                }

                $count++;
            }
        }, $limit);

        if (!$dry) {
            $this->state->saveMap('organizations', $orgMap);
            
            // Write credentials CSV
            $credRows = array_map(fn($c) => [
                $c['legacy_cstm_id'],
                $c['new_customer_id'],
                $c['employee_id'],
                $c['name'],
                $c['email'],
                $c['password'],
                $c['role'],
            ], $allCredentials);
            
            $this->report->csv('customers_credentials.csv', 
                ['legacy_cstm_id', 'new_customer_id', 'employee_id', 'name', 'email', 'password', 'role'], 
                $credRows
            );
        }

        $out->writeln("  ✓ Imported organizations: {$count}");
        $out->writeln("  ✓ Credentials exported: ".count($allCredentials));
    }

    protected function importCompanyBranches(int $companyOrgId, bool $dry, ?int $limit, OutputInterface $out): void
    {
        $count = 0;
        $this->branchesReader->chunk(function($rows) use ($companyOrgId, $dry, &$count){
            foreach ($rows as $r) {
                $payload = $this->branchTransformer->fromLegacyCompanyBranch($r, $companyOrgId);
                if (!$dry) {
                    $this->branchWriter->create($payload);
                }
                $count++;
            }
        }, $limit);
        $out->writeln("  ✓ Imported company branches: {$count} (organization_id={$companyOrgId})");
    }

    /**
     * Ensure every organization (except vendor) has at least one head branch
     * This phase catches any organizations that failed to get a branch in Phase 3
     */
    protected function ensureAllOrganizationsHaveBranches(bool $dry, OutputInterface $out): void
    {
        $vendorOrgId = (int) config('legacy_import.company_org_id', 1);
        $created = 0;

        // Get organizations without branches
        $orgsWithoutBranches = \DB::table('organizations as o')
            ->leftJoin('branches as b', 'o.id', '=', 'b.organization_id')
            ->whereNull('b.id')
            ->where('o.id', '!=', $vendorOrgId)
            ->select('o.*')
            ->get();

        foreach ($orgsWithoutBranches as $org) {
            if ($dry) {
                $created++;
                continue;
            }

            // Get legacy customer data to extract cstm_branch
            $legacyCustomer = null;
            if ($org->legacy_cstm_id) {
                $legacyCustomer = \DB::connection('mysql_legacy')
                    ->table('customers')
                    ->where('cstm_id', $org->legacy_cstm_id)
                    ->first();
            }

            $biolabBranchId = ($legacyCustomer && $legacyCustomer->cstm_branch) 
                ? (int)$legacyCustomer->cstm_branch 
                : 1; // Default to Aden (branch ID 1)

            // Create head branch
            \DB::table('branches')->insert([
                'name_en' => config('legacy_import.default_branch_name_en', 'Head Office'),
                'name_ar' => config('legacy_import.default_branch_name_ar', 'المقر الرئيسي'),
                'organization_id' => $org->id,
                'address_en' => 'Main Branch',
                'address_ar' => 'الفرع الرئيسي',
                'country_id' => config('legacy_import.target_country_id', 248),
                'state_id' => config('legacy_import.fallback_state_id', 4960),
                'city_id' => config('legacy_import.fallback_city_id', 150195),
                'is_active' => 1,
                'biolab_branch_id' => $biolabBranchId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $created++;
        }

        $out->writeln("  ✓ Ensured all organizations have branches (created {$created} missing branches)");
    }

    /**
     * بعد ما نفذنا إدخال فروع الشركة (Biolab)، نربط فرع العميل الرئيسي بفرع Biolab
     * باستخدام قيمة cstm_branch من قاعدة البيانات القديمة.
     *
     * Note: نفذنا الخطوة دي هنا علشان نتأكد إن فروع Biolab موجودة بالفعل
     */
    protected function linkHeadBranchesToVendorByLegacy(bool $dry, ?int $limit, OutputInterface $out): void
    {
        $companyOrgId = (int) config('legacy_import.company_org_id', 1);
        $updated = 0;

        $this->customersReader->chunk(function($rows) use (&$updated, $dry, $companyOrgId) {
            foreach ($rows as $r) {
                $legacyCstmId = (int) ($r['cstm_id'] ?? 0);
                $legacyVendorBranchId = (int) ($r['cstm_branch'] ?? 0);

                if ($legacyCstmId <= 0 || $legacyVendorBranchId <= 0) {
                    continue;
                }

                // تحقق من وجود فرع Biolab بنفس الـ ID (إدخال الفروع يحافظ على نفس الـ IDs)
                $vendorExists = DB::table('branches')
                    ->where('id', $legacyVendorBranchId)
                    ->where('organization_id', $companyOrgId)
                    ->exists();
                if (!$vendorExists) {
                    continue;
                }

                // جيب الـ organization اللي ليه legacy_cstm_id
                $orgId = DB::table('organizations')
                    ->where('legacy_cstm_id', $legacyCstmId)
                    ->value('id');
                if (!$orgId) {
                    continue;
                }

                // حدث أول فرع (الفرع الرئيسي) لهذا الـ organization
                if (!$dry) {
                    DB::table('branches')
                        ->where('organization_id', $orgId)
                        ->orderBy('id')
                        ->limit(1)
                        ->update(['biolab_branch_id' => $legacyVendorBranchId]);
                }
                $updated++;
            }
        }, $limit);

        $out->writeln("  ✓ Linked head branches to vendor branches: {$updated}");
    }
}
