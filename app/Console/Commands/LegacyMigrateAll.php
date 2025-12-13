<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\LegacyImport\Readers\PostsReader;
use App\Services\LegacyImport\Transformers\TicketTransformer;
use App\Services\LegacyImport\Writers\TicketWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\Process\Process;

class LegacyMigrateAll extends Command
{
    protected $signature = 'legacy:migrate:all
                {--dry : Dry-run mode}
                {--limit= : Limit per section}
				{--skip= : Skip phases (comma-separated: seeders,part1,part2,branches,users,tickets,visits_repair,media,fixes,analysis,status,sales)}
            ';

    protected $description = 'تشغيل جميع عمليات النقل بالترتيب الصحيح';

    protected array $summary = [];

    protected float $startTime;

    public function handle(): int
    {
        $this->startTime = microtime(true);
        $dry = $this->option('dry');
        $limit = $this->option('limit');
        $skip = $this->option('skip') ? explode(',', $this->option('skip')) : [];

        $this->info('══════════════════════════════════════════════════════════════');
        $this->info('           Legacy Data Migration - Complete Process            ');
        $this->info('══════════════════════════════════════════════════════════════');
        $this->newLine();

        if ($dry) {
            $this->info('🔍 Running in DRY-RUN mode');
        } else {
            $this->warn('⚠️  Running in WRITE mode - Data will be inserted');
        }

        $this->newLine();

        // Phase 0: Clean existing data and run seeders
        if (! $dry) {
            $this->runPhase('Preparation', function () use ($skip) {
                // Clean existing migration data FIRST (before seeders)
                $this->info('  Cleaning existing migration data...');
                $this->truncateMigrationTables();
                $this->info('  ✓ Data cleaned');

                // Clean import state for fresh run
                DB::table('import_state')->truncate();

                if (! in_array('seeders', $skip)) {
                    $this->info('Running seeders...');

                    // 1. World seeder with increased memory limit
                    $this->info('  1. Running WorldSeeder with increased memory limit...');
                    $process = new Process([
                        'php',
                        '-d',
                        'memory_limit=512M',
                        'artisan',
                        'db:seed',
                        '--class=WorldSeeder',
                    ]);
                    $process->setTimeout(300);
                    $process->run(function ($type, $buffer) {
                        echo $buffer;
                    });

                    if (! $process->isSuccessful()) {
                        throw new \Exception('WorldSeeder failed: '.$process->getErrorOutput());
                    }

                    $this->info('     ✓ WorldSeeder completed');

                    // 2. Keep only Yemen data
                    $this->info('  2. Filtering to keep only Yemen data...');
                    $this->keepOnlyYemenData();
                    $this->info('     ✓ Yemen data filtered');

                    // 3. Permissions (creates super-admin role)
                    $this->info('  3. Running PermissionsSeeder...');
                    $this->call('db:seed', ['--class' => 'Database\\Seeders\\PermissionsSeeder']);
                    $this->info('     ✓ PermissionsSeeder completed');

                    // 4. Company organization
                    $this->info('  4. Running CompanyOrganizationSeeder...');
                    $this->call('db:seed', ['--class' => 'Database\\Seeders\\CompanyOrganizationSeeder']);
                    $this->info('     ✓ CompanyOrganizationSeeder completed');

                    // 5. Admin seeder - only if we're NOT importing users
                    if (in_array('users', $skip)) {
                        $this->info('  5. Running AdminSeeder...');
                        $this->call('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);
                        $this->assignSuperAdminRole();
                        $this->info('     ✓ AdminSeeder completed');
                    }
                }

                return ['preparation_complete' => true];
            });
        }

        // Phase 1: Organizations & Customers
        if (! in_array('part1', $skip)) {
            $this->runPhase('Part 1: Organizations & Customers', function () use ($limit) {
                $options = array_filter([
                    '--limit' => $limit,
                    '--dry' => $this->option('dry'),
                ]);

                Artisan::call('legacy:migrate:part1', $options);
                $output = Artisan::output();

                // Parse output for stats
                preg_match('/Imported organizations: (\d+)/', $output, $orgs);
                preg_match('/Credentials exported: (\d+)/', $output, $creds);
                preg_match('/Imported company branches: (\d+)/', $output, $branches);

                return [
                    'organizations' => (int) ($orgs[1] ?? 0),
                    'credentials' => (int) ($creds[1] ?? 0),
                    'branches' => (int) ($branches[1] ?? 0),
                ];
            });
        }

        // Phase 2: Products & Equipment
        if (! in_array('part2', $skip)) {
            $this->runPhase('Part 2: Products & Equipment', function () use ($limit) {
                $options = array_filter([
                    '--limit' => $limit,
                    '--dry' => $this->option('dry'),
                ]);

                Artisan::call('legacy:migrate:part2', $options);
                $output = Artisan::output();

                preg_match('/Products: (\d+)/', $output, $products);
                preg_match('/Serials Created: (\d+)/', $output, $serials);

                return [
                    'products' => (int) ($products[1] ?? 0),
                    'serials' => (int) ($serials[1] ?? 0),
                ];
            });
        }

        // Phase 3: Branches (before users to satisfy FK constraints)
        //
        // NOTE:
        // - Company (Biolab) branches are already imported in Part 1 (legacy:migrate:part1)
        //   via Part1Importer::importCompanyBranches(), preserving legacy IDs.
        // - Running legacy:migrate:branches again here would re-import the same branches
        //   using auto-increment IDs, causing duplicated Biolab branches.
        // - To keep legacy:migrate:all idempotent and avoid duplicates, we now skip
        //   this phase automatically if vendor branches already exist.
        if (! in_array('branches', $skip)) {
            $this->runPhase('Branches', function () use ($limit) {
                // If vendor (company) branches already exist, assume Part 1 handled them
                $vendorOrgId = (int) config('legacy_import.company_org_id', 1);
                $vendorBranchesCount = DB::table('branches')
                    ->where('organization_id', $vendorOrgId)
                    ->count();

                if ($vendorBranchesCount > 0 && ! $this->option('dry')) {
                    // Skip re-running legacy:migrate:branches to avoid duplicates
                    return [
                        'branches' => $vendorBranchesCount,
                        'skipped_reason' => 'Vendor branches already imported in Part 1',
                    ];
                }

                $options = array_filter([
                    '--limit' => $limit,
                    '--dry' => $this->option('dry'),
                ]);

                Artisan::call('legacy:migrate:branches', $options);
                $output = Artisan::output();

                preg_match('/Imported branches: (\d+)/', $output, $branches);

                return [
                    'branches' => (int) ($branches[1] ?? 0),
                ];
            });
        }

        // Phase 4: Users (before tickets to satisfy FK constraints)
        if (! in_array('users', $skip)) {
            $this->runPhase('Users & Employees', function () use ($limit) {
                $options = array_filter([
                    '--limit' => $limit,
                    '--dry' => $this->option('dry'),
                ]);

                Artisan::call('legacy:migrate:users', $options);
                $output = Artisan::output();

                preg_match_all('/Imported (\w+): (\d+)/', $output, $matches, PREG_SET_ORDER);

                $stats = [];
                foreach ($matches as $match) {
                    $stats[$match[1]] = (int) $match[2];
                }

                // Reassign super-admin role after import
                $this->assignSuperAdminRole();

                return $stats;
            });
        }

        // Phase 5: Tickets
        if (! in_array('tickets', $skip)) {
            $this->runPhase('Tickets & Visits', function () use ($limit) {
                $options = array_filter([
                    '--limit' => $limit,
                    '--dry' => $this->option('dry'),
                ]);

                Artisan::call('legacy:migrate:tickets', $options);
                $output = Artisan::output();

                preg_match('/Imported tickets: (\d+)/', $output, $tickets);
                preg_match('/Skipped \(equipment not found\): (\d+)/', $output, $skipped);

                return [
                    'tickets' => (int) ($tickets[1] ?? 0),
                    'skipped_equipment' => (int) ($skipped[1] ?? 0),
                ];
            });
        }

        // Phase 6: Fix ticket visits from pst_repair (inlined)
        if (! in_array('visits_repair', $skip)) {
            $this->runPhase('Fix Ticket Visits from pst_repair', function () use ($limit, $dry) {
                $stats = $this->inlineFixTicketVisitsFromPstRepair(
                    $limit ? (int) $limit : null,
                    (bool) $dry
                );

                return $stats;
            });
        }

        // Phase 7: Media handling (attach missing docs + migrate attachments to visits)
        if (! in_array('media', $skip)) {
            $this->runPhase('Media Handling', function () use ($dry) {
                $attachStats = $this->attachMissingDocumentsFromReport((bool) $dry);
                $migrateStats = $this->migrateTicketAttachmentsToVisits((bool) $dry);

                return [
                    'attach_found' => $attachStats['found'] ?? 0,
                    'attach_attached' => $attachStats['attached'] ?? 0,
                    'attach_not_found' => $attachStats['not_found'] ?? 0,
                    'migrated' => $migrateStats['migrated'] ?? 0,
                    'migrated_skipped' => $migrateStats['skipped'] ?? 0,
                    'migrated_errors' => $migrateStats['errors'] ?? 0,
                ];
            });
        }

        // Phase 8: Ticket fixes (serials + assignments + branch relations) - inlined
        if (! in_array('fixes', $skip)) {
            $this->runPhase('Fix Missing Tickets & Equipment', function () use ($dry) {
                if ($dry) {
                    // Estimate only
                    return [
                        'created_serials' => 0,
                        'assigned_tickets' => 0,
                        'found_documents' => 0,
                        'fixed_vendor_branches' => 0,
                        'fixed_branch_customers' => 0,
                        'dry_run' => true,
                    ];
                }
                $createdSerials = $this->createMissingProductSerials();
                $assignedTickets = $this->assignEngineersAndBranches();
                // Ensure branches & serials consistency (no orgs/serials left without branches)
                $fixedBranchesAndSerials = $this->fixMissingBranchesAndSerials();
                // Ensure vendor branches and branch_customer relations are consistent
                $fixedBranchRelations = $this->fixBranchRelations();

                // Reuse earlier attach results not needed; already in media phase
                return [
                    'created_serials' => $createdSerials,
                    'assigned_tickets' => $assignedTickets,
                    'fixed_branches' => $fixedBranchesAndSerials['branches'] ?? 0,
                    'fixed_serials' => $fixedBranchesAndSerials['serials'] ?? 0,
                    'fixed_vendor_branches' => $fixedBranchRelations['vendor_branches_updated'] ?? 0,
                    'fixed_branch_customers' => $fixedBranchRelations['branch_customer_fixed'] ?? 0,
                ];
            });
        }

        // Phase 9: Analyze missing posts
        if (! in_array('analysis', $skip) && ! $dry) {
            $this->runPhase('Analyze Missing Posts', function () {
                $ticketMap = json_decode(
                    DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
                    true
                );
                $migratedPosts = array_keys($ticketMap);
                $allPosts = DB::connection('mysql_legacy')
                    ->table('post')
                    ->pluck('pst_id')
                    ->toArray();
                $missing = array_diff($allPosts, $migratedPosts);

                $reasons = [
                    'customer_not_found' => 0,
                    'customer_not_migrated' => 0,
                    'equipment_not_found' => 0,
                    'pst_repair_not_migrated' => 0,
                    'other' => 0,
                ];

                $details = [];
                foreach ($missing as $postId) {
                    $post = DB::connection('mysql_legacy')
                        ->table('post')
                        ->where('pst_id', $postId)
                        ->first();

                    if (! $post) {
                        $reasons['other']++;

                        continue;
                    }

                    // Check customer
                    if (! $post->pst_cstm || $post->pst_cstm == 0) {
                        $reasons['customer_not_found']++;
                        $details[] = "Post {$postId}: No customer";

                        continue;
                    }

                    $customerExists = DB::connection('mysql_legacy')
                        ->table('customers')
                        ->where('cstm_id', $post->pst_cstm)
                        ->exists();

                    if (! $customerExists) {
                        $reasons['customer_not_found']++;
                        $details[] = "Post {$postId}: Customer {$post->pst_cstm} not found in legacy";

                        continue;
                    }

                    $customerMigrated = DB::table('customers')
                        ->where('legacy_cstm_id', $post->pst_cstm)
                        ->exists();

                    if (! $customerMigrated) {
                        $reasons['customer_not_migrated']++;
                        $details[] = "Post {$postId}: Customer {$post->pst_cstm} not migrated";

                        continue;
                    }

                    // Check pst_repair
                    if ($post->pst_repair && $post->pst_repair > 0) {
                        $parentMigrated = isset($ticketMap[$post->pst_repair]);
                        if (! $parentMigrated) {
                            $reasons['pst_repair_not_migrated']++;
                            $details[] = "Post {$postId}: Parent post {$post->pst_repair} not migrated";

                            continue;
                        }
                    }

                    // Check equipment
                    if ($post->pst_equipment && $post->pst_equipment > 0) {
                        $equipmentExists = DB::connection('mysql_legacy')
                            ->table('equipment')
                            ->where('eqp_id', $post->pst_equipment)
                            ->exists();

                        if (! $equipmentExists) {
                            $reasons['equipment_not_found']++;
                            $details[] = "Post {$postId}: Equipment {$post->pst_equipment} not found";

                            continue;
                        }
                    }

                    $reasons['other']++;
                    $details[] = "Post {$postId}: Unknown reason";
                }

                $this->info('  Total missing posts: '.count($missing));
                $this->info('  Reasons breakdown:');
                foreach ($reasons as $reason => $count) {
                    if ($count > 0) {
                        $this->info("    • {$reason}: {$count}");
                    }
                }

                // Save details to report
                if (! empty($details)) {
                    $reportsPath = config('legacy_import.reports_output_path');
                    $reportFile = $reportsPath.'/missing_posts_analysis_'.date('Y-m-d_His').'.txt';
                    file_put_contents($reportFile, implode("\n", $details));
                    $this->info("  📄 Details saved to: {$reportFile}");
                }

                return [
                    'total_missing' => count($missing),
                    'reasons' => $reasons,
                ];
            });
        }

        // Phase 10: Verify and fix ticket statuses (if not dry run)
        if (! in_array('status', $skip) && ! $dry) {
            $this->runPhase('Verify & Fix Ticket Statuses', function () {
                // Analyze ticket statuses
                $analysis = $this->analyzeTicketStatuses();

                // Fix statuses if needed
                if ($analysis['needs_fix']) {
                    Artisan::call('legacy:fix:ticket-status', ['--batch-size' => 100]);
                    $output = Artisan::output();

                    preg_match('/Fixed (\d+) tickets/', $output, $fixed);

                    return [
                        'analysis' => $analysis,
                        'fixed_count' => (int) ($fixed[1] ?? 0),
                    ];
                }

                return [
                    'analysis' => $analysis,
                    'fixed_count' => 0,
                ];
            });
        }

        // Phase 11: Sales Orders
        if (! in_array('sales', $skip)) {
            $this->runPhase('Sales Orders', function () use ($limit) {
                $options = array_filter([
                    '--limit' => $limit,
                    '--dry' => $this->option('dry'),
                ]);

                Artisan::call('legacy:migrate:sales', $options);
                $output = Artisan::output();

                preg_match('/Imported: (\d+)/', $output, $orders);
                preg_match('/Events created: (\d+)/', $output, $events);

                return [
                    'orders' => (int) ($orders[1] ?? 0),
                    'events' => (int) ($events[1] ?? 0),
                ];
            });
        }

        // Final: Generate comprehensive report
        $this->newLine();
        $this->newLine();
        $this->generateFinalReport();

        // Post-migration tests
        if (! $dry) {
            $this->newLine();
            $this->runPostMigrationTests();
        }

        $elapsed = round(microtime(true) - $this->startTime, 2);
        $this->newLine();
        $this->info("⏱️  Total time: {$elapsed}s");
        $this->info('══════════════════════════════════════════════════════════════');
        $this->info('✅ Migration completed successfully!');
        $this->info('══════════════════════════════════════════════════════════════');

        return 0;
    }

    /**
     * Attach missing documents from the tickets_missing_documents.csv report.
     * Honors dry-run by counting without writing.
     */
    protected function attachMissingDocumentsFromReport(bool $isDryRun): array
    {
        $reportPath = storage_path('app/public/import-reports/tickets_missing_documents.csv');
        if (! file_exists($reportPath)) {
            return ['found' => 0, 'attached' => 0, 'not_found' => 0];
        }

        $rows = array_map('str_getcsv', file($reportPath));
        if (! empty($rows)) {
            array_shift($rows);
        }

        $searchPaths = [
            config('legacy_import.legacy_images_path'),
            config('legacy_import.legacy_docs_path'),
        ];

        $found = 0;
        $attached = 0;
        $notFound = 0;

        foreach ($rows as $row) {
            if (count($row) < 3) {
                continue;
            }
            $ticketId = (int) ($row[1] ?? 0);
            $filename = trim((string) ($row[2] ?? ''));
            if ($ticketId <= 0 || $filename === '') {
                continue;
            }
            $filePath = null;
            foreach ($searchPaths as $base) {
                if ($base && file_exists(rtrim($base, '/').'/'.$filename)) {
                    $filePath = rtrim($base, '/').'/'.$filename;
                    break;
                }
            }
            if (! $filePath) {
                $notFound++;

                continue;
            }
            $found++;
            if ($isDryRun) {
                continue;
            }
            $ticket = Ticket::find($ticketId);
            if (! $ticket) {
                continue;
            }
            try {
                $ticket->addMedia($filePath)
                    ->preservingOriginal()
                    ->toMediaCollection('attachments');
                $attached++;
            } catch (\Throwable $e) {
                // ignore and continue
            }
        }

        return ['found' => $found, 'attached' => $attached, 'not_found' => $notFound];
    }

    /**
     * Migrate Ticket attachments to TicketVisit report_pdf collection.
     */
    protected function migrateTicketAttachmentsToVisits(bool $isDryRun): array
    {
        $mediaFiles = Media::where('model_type', Ticket::class)
            ->where('collection_name', 'attachments')
            ->get();

        $migrated = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($mediaFiles as $media) {
            try {
                $ticket = Ticket::find($media->model_id);
                if (! $ticket) {
                    $skipped++;

                    continue;
                }
                $visit = $ticket->visits()
                    ->with('reportForm')
                    ->orderBy('visit_no', 'desc')
                    ->get()
                    ->firstWhere('reportForm', '!=', null);
                if (! $visit) {
                    $visit = $ticket->visits()->orderBy('visit_no', 'desc')->first();
                }
                if (! $visit) {
                    $skipped++;

                    continue;
                }
                $existing = $visit->getMedia('report_pdf')
                    ->where('file_name', $media->file_name)
                    ->first();
                if ($existing) {
                    if (! $isDryRun) {
                        $media->delete();
                    }
                    $migrated++;

                    continue;
                }
                if ($isDryRun) {
                    $migrated++;

                    continue;
                }
                $filePath = $media->getPath();
                if (! file_exists($filePath)) {
                    $skipped++;

                    continue;
                }
                $visit->addMedia($filePath)
                    ->usingName($media->name)
                    ->usingFileName($media->file_name)
                    ->toMediaCollection('report_pdf');
                $media->delete();
                $migrated++;
            } catch (\Throwable $e) {
                $errors++;

                continue;
            }
        }

        return ['migrated' => $migrated, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * From LegacyFixTickets: create missing product_serials.
     */
    protected function createMissingProductSerials(): int
    {
        $created = 0;
        $tickets = DB::table('tickets')->whereNull('product_serial_id')->get();
        $ticketMap = json_decode(
            DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
            true
        );
        $reverseMap = array_flip($ticketMap);

        foreach ($tickets as $ticket) {
            $postId = $reverseMap[$ticket->id] ?? null;
            if (! $postId) {
                continue;
            }
            $post = DB::connection('mysql_legacy')->table('post')->where('pst_id', $postId)->first();
            if (! $post || ! $post->pst_equipment) {
                continue;
            }
            $eqp = DB::connection('mysql_legacy')->table('equipment')->where('eqp_id', $post->pst_equipment)->first();
            if (! $eqp) {
                continue;
            }
            $productName = trim($eqp->eqp_name) ?: 'Unknown Equipment';
            $manufacturerString = $eqp->eqp_mnfctr ?? '';
            $manufacturerId = null;
            if (! empty($manufacturerString)) {
                $manufacturerId = \App\Services\LegacyImport\Writers\ProductWriter::findOrCreateManufacturer($manufacturerString);
            }

            $product = DB::table('products')
                ->where('name_en', $productName)
                ->where('manufacturer_id', $manufacturerId)
                ->where('model', $eqp->eqp_model ?? '')
                ->first();
            $productId = $product ? $product->id : DB::table('products')->insertGetId([
                'name_en' => $productName,
                'name_ar' => $productName,
                'manufacturer_id' => $manufacturerId,
                'model' => $eqp->eqp_model ?? '',
                'description_en' => $eqp->eqp_details ?? '',
                'description_ar' => $eqp->eqp_details ?? '',
                'price' => $eqp->eqp_price ?? 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $serialNumber = 'EQP_'.$post->pst_equipment;
            $existingSerial = DB::table('product_serials')->where('serial_number', $serialNumber)->first();
            $serialIdToUse = $existingSerial->id ?? null;
            if (! $serialIdToUse) {
                $customer = DB::table('customers')->where('id', $ticket->customer_id)->first();
                $serialIdToUse = DB::table('product_serials')->insertGetId([
                    'product_id' => $productId,
                    'serial_number' => $serialNumber,
                    'organization_id' => $customer->organization_id ?? null,
                    'status' => 'working',
                    'legacy_customer_id' => $post->pst_cstm,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $created++;
            }
            DB::table('tickets')->where('id', $ticket->id)->update(['product_serial_id' => $serialIdToUse]);
        }

        return $created;
    }

    /**
     * Final safety net:
     * - Ensure every organization (except vendor) has at least one head branch.
     * - Ensure every product_serial with organization_id has a branch_id.
     *
     * This mirrors the manual fixes we applied during testing so that
     * `legacy:migrate:all` is safe to run end-to-end on a fresh database.
     */
    protected function fixMissingBranchesAndSerials(): array
    {
        $vendorOrgId = (int) config('legacy_import.company_org_id', 1);

        $branchesCreated = 0;
        $serialsUpdated = 0;

        // 1) Ensure all organizations have at least one branch
        $orgsWithoutBranches = DB::table('organizations as o')
            ->leftJoin('branches as b', 'o.id', '=', 'b.organization_id')
            ->whereNull('b.id')
            ->where('o.id', '!=', $vendorOrgId)
            ->select('o.*')
            ->get();

        foreach ($orgsWithoutBranches as $org) {
            // Try to read legacy customer to get preferred Biolab branch
            $legacyCustomer = null;
            if ($org->legacy_cstm_id) {
                $legacyCustomer = DB::connection('mysql_legacy')
                    ->table('customers')
                    ->where('cstm_id', $org->legacy_cstm_id)
                    ->first();
            }

            $biolabBranchId = ($legacyCustomer && $legacyCustomer->cstm_branch)
                ? (int) $legacyCustomer->cstm_branch
                : 1; // Default to Aden

            DB::table('branches')->insert([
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
            $branchesCreated++;
        }

        // 2) Ensure all product_serials with organization_id have branch_id
        $serials = DB::table('product_serials')
            ->whereNotNull('organization_id')
            ->whereNull('branch_id')
            ->get();

        foreach ($serials as $serial) {
            $headBranchId = DB::table('branches')
                ->where('organization_id', $serial->organization_id)
                ->orderBy('id')
                ->value('id');

            if ($headBranchId) {
                DB::table('product_serials')
                    ->where('id', $serial->id)
                    ->update(['branch_id' => $headBranchId]);
                $serialsUpdated++;
            }
        }

        return [
            'branches' => $branchesCreated,
            'serials' => $serialsUpdated,
        ];
    }

    /**
     * Ensure Biolab (vendor) branches and branch_customer relations are consistent.
     *
     * - All vendor branches must have NULL biolab_branch_id (we only use this on client branches
     *   to link them to a vendor branch).
     * - All branch_customer records must point to the client's own organization head branch,
     *   not to a Biolab/vendor branch.
     */
    protected function fixBranchRelations(): array
    {
        $vendorOrgId = (int) config('legacy_import.company_org_id', 1);

        // 1) Vendor branches: force biolab_branch_id to NULL
        $vendorBranchesUpdated = DB::table('branches')
            ->where('organization_id', $vendorOrgId)
            ->whereNotNull('biolab_branch_id')
            ->update(['biolab_branch_id' => null]);

        // 2) branch_customer: any relation currently pointing to a vendor branch
        //    should be moved to the client's head branch (first branch for the org),
        //    مع إزالة أية علاقات مكررة لنفس (customer_id, branch_id).
        $affected = 0;

        $rows = DB::table('branch_customer as bc')
            ->join('customers as c', 'bc.customer_id', '=', 'c.id')
            ->join('branches as b', 'bc.branch_id', '=', 'b.id')
            ->where('b.organization_id', $vendorOrgId)
            ->select('bc.id', 'bc.customer_id', 'bc.branch_id', 'c.organization_id')
            ->get();

        foreach ($rows as $row) {
            $headBranchId = DB::table('branches')
                ->where('organization_id', $row->organization_id)
                ->orderBy('id')
                ->value('id');

            if ($headBranchId) {
                // لو العلاقة المطلوبة (customer_id, headBranchId) موجودة بالفعل،
                // احذف الصف الحالي بدل ما تكرره.
                $duplicateExists = DB::table('branch_customer')
                    ->where('customer_id', $row->customer_id)
                    ->where('branch_id', $headBranchId)
                    ->where('id', '!=', $row->id)
                    ->exists();

                if ($duplicateExists) {
                    DB::table('branch_customer')
                        ->where('id', $row->id)
                        ->delete();
                } else {
                    DB::table('branch_customer')
                        ->where('id', $row->id)
                        ->update(['branch_id' => $headBranchId]);
                }

                $affected++;
            }
        }

        return [
            'vendor_branches_updated' => $vendorBranchesUpdated,
            'branch_customer_fixed' => $affected,
        ];
    }

    /**
     * From LegacyFixTickets: assign engineers and branches heuristically.
     */
    protected function assignEngineersAndBranches(): int
    {
        $assigned = 0;
        $tickets = DB::table('tickets')->whereNull('assigned_engineer_id')->get();
        $ticketMap = json_decode(
            DB::table('import_state')->where('section', 'ticket_map')->value('id_map') ?? '{}',
            true
        );
        $reverseMap = array_flip($ticketMap);
        $engineerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Technical Support')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        foreach ($tickets as $ticket) {
            $postId = $reverseMap[$ticket->id] ?? null;
            if (! $postId) {
                continue;
            }
            $post = DB::connection('mysql_legacy')->table('post')->where('pst_id', $postId)->first();
            if (! $post) {
                continue;
            }
            $engineerId = null;
            $branchId = null;
            if ($post->pst_usr && $post->pst_usr > 0) {
                $engineerId = $engineerMap[$post->pst_usr] ?? null;
            }
            if (! $engineerId && $ticket->assigned_branch_id) {
                $branchable = DB::table('branchables')
                    ->where('branch_id', $ticket->assigned_branch_id)
                    ->where('branchable_type', 'App\\Models\\Engineer')
                    ->first();
                if ($branchable) {
                    $engineerId = $branchable->branchable_id;
                    $branchId = $ticket->assigned_branch_id;
                }
            }
            if (! $engineerId) {
                $customer = DB::table('customers')->where('id', $ticket->customer_id)->first();
                if ($customer) {
                    $customerBranch = DB::table('branch_customer')->where('customer_id', $customer->id)->first();
                    if ($customerBranch) {
                        $clientBranch = DB::table('branches')->where('id', $customerBranch->branch_id)->first();
                        if ($clientBranch) {
                            $companyBranch = DB::table('branches')
                                ->where('organization_id', config('legacy_import.company_org_id'))
                                ->where('city_id', $clientBranch->city_id)
                                ->first();
                            if ($companyBranch) {
                                $branchId = $companyBranch->id;
                                $branchable = DB::table('branchables')
                                    ->where('branch_id', $branchId)
                                    ->where('branchable_type', 'App\\Models\\Engineer')
                                    ->first();
                                if ($branchable) {
                                    $engineerId = $branchable->branchable_id;
                                }
                            }
                        }
                    }
                }
            }
            if (! $engineerId) {
                $engineerId = DB::table('engineers')->orderBy('id')->value('id');
            }
            if ($engineerId || $branchId) {
                $updates = [];
                if ($engineerId) {
                    $updates['assigned_engineer_id'] = $engineerId;
                    if (! $branchId) {
                        $engineer = DB::table('engineers')->where('id', $engineerId)->first();
                        if ($engineer && $engineer->current_branch_id) {
                            $branchId = $engineer->current_branch_id;
                        }
                    }
                }
                if ($branchId) {
                    $updates['assigned_branch_id'] = $branchId;
                }
                if (! empty($updates)) {
                    DB::table('tickets')->where('id', $ticket->id)->update($updates);
                    $assigned++;
                }
            }
        }

        return $assigned;
    }

    /**
     * Inline logic from LegacyFixTicketVisitsFromPstRepair.
     */
    protected function inlineFixTicketVisitsFromPstRepair(?int $limit, bool $isDryRun): array
    {
        /** @var PostsReader $reader */
        $reader = app(PostsReader::class);
        /** @var TicketTransformer $transformer */
        $transformer = app(TicketTransformer::class);
        /** @var TicketWriter $writer */
        $writer = app(TicketWriter::class);

        $ticketMapJson = DB::table('import_state')->where('section', 'ticket_map')->value('id_map');
        $ticketMap = $ticketMapJson ? json_decode($ticketMapJson, true) : [];
        $engineerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Technical Support')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        $query = DB::connection('mysql_legacy')
            ->table('post')
            ->where('pst_repair', '!=', 0)
            ->whereNotNull('pst_repair')
            ->orderBy('pst_id');
        if ($limit) {
            $query->limit($limit);
        }
        $posts = $query->get();

        $fixed = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($posts as $post) {
            try {
                $postId = (int) $post->pst_id;
                $parentPostId = (int) $post->pst_repair;
                $parentTicketId = $ticketMap[$parentPostId] ?? null;
                if (! $parentTicketId) {
                    $skipped++;

                    continue;
                }
                $parentTicket = Ticket::find($parentTicketId);
                if (! $parentTicket) {
                    $skipped++;

                    continue;
                }
                $currentTicketId = $ticketMap[$postId] ?? null;
                $currentTicket = $currentTicketId ? Ticket::find($currentTicketId) : null;

                $maxVisitNo = DB::table('ticket_visits')
                    ->where('ticket_id', $parentTicket->id)
                    ->max('visit_no');
                $nextVisitNo = ($maxVisitNo ?? 0) + 1;

                $transfers = $reader->getTransfers($postId);
                $achievementReport = $reader->getAchievementReport($postId);
                $documents = $reader->getDocuments($postId);
                $statusHistory = $reader->getStatusHistory($postId);
                $completionTimestamp = null;
                foreach ($statusHistory as $entry) {
                    $status = (int) ($entry['order_status'] ?? 0);
                    if ($status == 5) {
                        $completionTimestamp = $entry['date_status'] ?? null;
                        break;
                    }
                }
                $postArray = (array) $post;
                $visitPayload = $transformer->buildVisitFromPost(
                    $postArray,
                    $transfers,
                    $engineerMap,
                    $achievementReport,
                    $completionTimestamp,
                    $nextVisitNo
                );
                if (! $visitPayload) {
                    $parentEngineerId = $parentTicket->assigned_engineer_id;
                    if ($parentEngineerId) {
                        $postDate = $postArray['pst_cdate'] ?? now();
                        $startedAt = ! empty($transfers) ? ($transfers[0]['cdate'] ?? $postDate) : $postDate;
                        $endedAt = null;
                        $isFinal = false;
                        if ($achievementReport !== null) {
                            $endedAt = $completionTimestamp ?? $startedAt;
                            $isFinal = true;
                        }
                        $pstType = (int) ($postArray['pst_type'] ?? 0);
                        $source = ($pstType == 1) ? 'periodic' : 'client_request';
                        $visitPayload = [
                            'visit_no' => $nextVisitNo,
                            'engineer_id' => $parentEngineerId,
                            'source' => $source,
                            'scheduled_for' => $startedAt,
                            'started_at' => $startedAt,
                            'ended_at' => $endedAt,
                            'is_final' => $isFinal,
                        ];
                    }
                }
                if (! $visitPayload) {
                    $skipped++;

                    continue;
                }
                if (! $isDryRun) {
                    DB::transaction(function () use (
                        $writer,
                        $parentTicket,
                        $currentTicket,
                        $visitPayload,
                        $achievementReport,
                        $documents,
                        $postArray,
                        $postId,
                        $ticketMap
                    ) {
                        $visit = $writer->createVisit($parentTicket->id, $visitPayload);
                        if ($visit) {
                            if ($achievementReport !== null) {
                                $jobCompleted = isset($achievementReport['ach_done']) ? ($achievementReport['ach_done'] == 1) : false;
                                $writer->createReportForm($visit->id, [
                                    'description' => $postArray['pst_content'] ?? null,
                                    'note' => $postArray['pst_note_trans'] ?? null,
                                    'job_completed' => $jobCompleted,
                                ]);
                            }
                            if (! empty($documents)) {
                                foreach ($documents as $doc) {
                                    if ($doc['pst_sign_img'] ?? null) {
                                        $writer->createSignature($visit->id, [
                                            'signed_by_role' => 'customer',
                                            'name' => $doc['pst_cstm_name'] ?? null,
                                            'signed_at' => $doc['pst_cdate'] ?? now(),
                                        ]);
                                    }
                                }
                                if ($achievementReport && $visit->engineer_id) {
                                    $writer->createSignature($visit->id, [
                                        'signed_by_role' => 'customer',
                                        'name' => null,
                                        'signed_at' => $visitPayload['ended_at'] ?? now(),
                                    ]);
                                }
                            }
                            foreach ($documents as $doc) {
                                $files = explode(',', $doc['pst_doc'] ?? '');
                                foreach ($files as $file) {
                                    $file = trim($file);
                                    if ($file) {
                                        $writer->attachDocumentToVisit($visit, $file, 'report_pdf');
                                    }
                                }
                            }
                            $ticketMapJson = DB::table('import_state')->where('section', 'ticket_map')->value('id_map');
                            $ticketMap = $ticketMapJson ? json_decode($ticketMapJson, true) : [];
                            $visitMapJson = DB::table('import_state')->where('section', 'visit_map')->value('id_map');
                            $visitMap = $visitMapJson ? json_decode($visitMapJson, true) : [];
                            if ($currentTicket) {
                                unset($ticketMap[$postId]);
                                $currentTicket->delete();
                            }
                            $ticketMap[$postId] = $parentTicket->id;
                            $visitMap[$postId] = $visit->id;
                            DB::table('import_state')->updateOrInsert(
                                ['section' => 'ticket_map'],
                                [
                                    'id_map' => json_encode($ticketMap),
                                    'updated_at' => now(),
                                    'created_at' => DB::raw('COALESCE(created_at, NOW())'),
                                ]
                            );
                            DB::table('import_state')->updateOrInsert(
                                ['section' => 'visit_map'],
                                [
                                    'id_map' => json_encode($visitMap),
                                    'updated_at' => now(),
                                    'created_at' => DB::raw('COALESCE(created_at, NOW())'),
                                ]
                            );
                        }
                    });
                }
                $fixed++;
            } catch (\Throwable $e) {
                $errors++;
            }
        }

        return ['fixed' => $fixed, 'skipped' => $skipped, 'errors' => $errors];
    }

    protected function runPhase(string $name, callable $callback): void
    {
        $this->info("=== {$name} ===");
        $startTime = microtime(true);

        try {
            $result = $callback();
            $elapsed = round(microtime(true) - $startTime, 2);

            $this->summary[$name] = array_merge($result, [
                'success' => true,
                'time' => $elapsed,
            ]);

            $this->info("  ✓ Completed in {$elapsed}s");
        } catch (\Exception $e) {
            $elapsed = round(microtime(true) - $startTime, 2);
            $this->summary[$name] = [
                'success' => false,
                'error' => $e->getMessage(),
                'time' => $elapsed,
            ];

            $this->error("  ✗ Failed: {$e->getMessage()}");
        }

        $this->newLine();
    }

    protected function assignSuperAdminRole(): void
    {
        $users = DB::table('users')->whereIn('id', [1, 2])->get();

        foreach ($users as $user) {
            $userModel = \App\Models\User::find($user->id);
            if ($userModel) {
                // Use setDefaultGuard to ensure we're using the right guard
                app()[\Spatie\Permission\PermissionRegistrar::class]->setPermissionsTeamId(null);

                if (! $userModel->hasRole('super-admin', 'api')) {
                    $userModel->assignRole('super-admin');
                    $this->info("  ✓ Assigned super-admin role to user {$user->id}");
                }
            }
        }
    }

    protected function generateFinalReport(): void
    {
        $this->info('══════════════════════════════════════════════════════════════');
        $this->info('                    FINAL MIGRATION REPORT                     ');
        $this->info('══════════════════════════════════════════════════════════════');
        $this->newLine();

        // Count current data
        $stats = [
            'Organizations' => DB::table('organizations')->count(),
            'Customers' => DB::table('customers')->count(),
            'Employees' => DB::table('employees')->count(),
            'Branches' => DB::table('branches')->count(),
            'Products' => DB::table('products')->count(),
            'Product Serials' => DB::table('product_serials')->count(),
            'Users' => DB::table('users')->count(),
            'Engineers' => DB::table('engineers')->count(),
            'Sellers' => DB::table('sellers')->count(),
            'Exhibitions' => DB::table('exhibitions')->count(),
            'Deliveries' => DB::table('deliveries')->count(),
            'Stockers' => DB::table('stockers')->count(),
            'Tickets' => DB::table('tickets')->count(),
            'Ticket Visits' => DB::table('ticket_visits')->count(),
            'Report Forms' => DB::table('ticket_report_forms')->count(),
            'Signatures' => DB::table('ticket_report_signatures')->count(),
            'Sales Orders' => DB::table('sales_orders')->count(),
            'Sales Events' => DB::table('sales_order_events')->count(),
            'Media Files' => DB::table('media')->count(),
        ];

        foreach ($stats as $label => $count) {
            $this->info(str_pad("  • {$label}:", 25).number_format($count));
        }

        $this->newLine();

        // Validation checks
        $this->info('📊 Validation Checks:');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        $checks = [
            'Tickets with equipment' => [
                'current' => DB::table('tickets')->whereNotNull('product_serial_id')->count(),
                'total' => DB::table('tickets')->count(),
            ],
            'Tickets with engineer' => [
                'current' => DB::table('tickets')->whereNotNull('assigned_engineer_id')->count(),
                'total' => DB::table('tickets')->count(),
            ],
            'Tickets with branch' => [
                'current' => DB::table('tickets')->whereNotNull('assigned_branch_id')->count(),
                'total' => DB::table('tickets')->count(),
            ],
        ];

        foreach ($checks as $label => $data) {
            $pct = $data['total'] > 0 ? round(($data['current'] / $data['total']) * 100, 1) : 0;
            $status = $pct == 100 ? '✅' : '⚠️';
            $this->info("  {$status} {$label}: {$data['current']}/{$data['total']} ({$pct}%)");
        }

        $this->newLine();

        // Write report to file
        $this->writeReportToFile($stats);
    }

    protected function writeReportToFile(array $stats): void
    {
        $reportsPath = config('legacy_import.reports_output_path');
        if (! is_dir($reportsPath)) {
            mkdir($reportsPath, 0755, true);
        }

        $reportFile = $reportsPath.'/migration_summary_'.date('Y-m-d_His').'.txt';

        $content = "════════════════════════════════════════════════════════════\n";
        $content .= "         Legacy Data Migration - Final Report             \n";
        $content .= "════════════════════════════════════════════════════════════\n\n";
        $content .= 'Date: '.date('Y-m-d H:i:s')."\n\n";

        $content .= "IMPORTED DATA:\n";
        $content .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        foreach ($stats as $label => $count) {
            $content .= str_pad("  • {$label}:", 25).number_format($count)."\n";
        }

        $content .= "\nPHASE SUMMARY:\n";
        $content .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        foreach ($this->summary as $phase => $result) {
            $status = $result['success'] ? '✅' : '❌';
            $content .= "{$status} {$phase}: {$result['time']}s\n";

            unset($result['success'], $result['time']);
            foreach ($result as $key => $value) {
                if (is_array($value)) {
                    $content .= "     • {$key}: ".json_encode($value)."\n";
                } else {
                    $content .= "     • {$key}: {$value}\n";
                }
            }
        }

        file_put_contents($reportFile, $content);
        $this->info("📄 Report saved to: {$reportFile}");
    }

    protected function runPostMigrationTests(): void
    {
        $this->info('══════════════════════════════════════════════════════════════');
        $this->info('                 POST-MIGRATION TESTS                          ');
        $this->info('══════════════════════════════════════════════════════════════');
        $this->newLine();

        $tests = [];

        // Test 1: Check legacy vs new counts
        // Count posts in ticket_map (includes tickets and visits)
        $legacyPosts = DB::connection('mysql_legacy')->table('post')->count();
        $ticketMapJson = DB::table('import_state')
            ->where('section', 'ticket_map')
            ->value('id_map');
        $ticketMap = $ticketMapJson ? json_decode($ticketMapJson, true) : [];
        $migratedPosts = count($ticketMap);
        $newTickets = DB::table('tickets')->count();
        $test1 = $legacyPosts == $migratedPosts;
        $tests[] = [
            'name' => 'Posts → Migrated count match',
            'status' => $test1 ? 'PASS' : 'FAIL',
            'expected' => $legacyPosts,
            'actual' => $migratedPosts,
            'tickets' => $newTickets,
        ];
        $this->info(($test1 ? '✅' : '❌')." Test 1: Posts → Migrated ({$migratedPosts}/{$legacyPosts})");

        // Test 2: Check customers
        $legacyCustomers = DB::connection('mysql_legacy')->table('customers')->count();
        $newOrganizations = DB::table('organizations')->whereNotNull('legacy_cstm_id')->count();
        $test2 = $legacyCustomers == $newOrganizations;
        $tests[] = [
            'name' => 'Customers → Organizations count match',
            'status' => $test2 ? 'PASS' : 'FAIL',
            'expected' => $legacyCustomers,
            'actual' => $newOrganizations,
        ];
        $this->info(($test2 ? '✅' : '❌')." Test 2: Customers → Organizations ({$newOrganizations}/{$legacyCustomers})");

        // Test 3: Check users
        $legacyUsers = DB::connection('mysql_legacy')->table('users')->count();
        $newUsersTotal = DB::table('users')->count()
            + DB::table('engineers')->count()
            + DB::table('sellers')->count()
            + DB::table('exhibitions')->count()
            + DB::table('deliveries')->count()
            + DB::table('stockers')->count();
        $test3 = $legacyUsers == $newUsersTotal;
        $tests[] = [
            'name' => 'Users total count match',
            'status' => $test3 ? 'PASS' : 'FAIL',
            'expected' => $legacyUsers,
            'actual' => $newUsersTotal,
        ];
        $this->info(($test3 ? '✅' : '❌')." Test 3: Users total ({$newUsersTotal}/{$legacyUsers})");

        // Test 4: Check tickets have equipment
        $ticketsWithSerial = DB::table('tickets')->whereNotNull('product_serial_id')->count();
        $totalTickets = DB::table('tickets')->count();
        $pct = $totalTickets > 0 ? round(($ticketsWithSerial / $totalTickets) * 100, 1) : 0;
        $test4 = $pct == 100;
        $tests[] = [
            'name' => 'All tickets have equipment',
            'status' => $test4 ? 'PASS' : 'FAIL',
            'percentage' => $pct,
        ];
        $this->info(($test4 ? '✅' : '❌')." Test 4: Tickets with equipment ({$pct}%)");

        // Test 5: Check super-admin users
        $superAdmins = DB::table('users')->where('type', 'super-admin')->count();
        $test5 = $superAdmins >= 2;
        $tests[] = [
            'name' => 'Super-admin users exist',
            'status' => $test5 ? 'PASS' : 'FAIL',
            'count' => $superAdmins,
        ];
        $this->info(($test5 ? '✅' : '❌')." Test 5: Super-admin users ({$superAdmins})");

        // Write test results
        $reportsPath = config('legacy_import.reports_output_path');
        $testFile = $reportsPath.'/migration_tests_summary.txt';

        $content = "POST-MIGRATION TEST RESULTS\n";
        $content .= 'Date: '.date('Y-m-d H:i:s')."\n\n";

        foreach ($tests as $test) {
            $content .= "[{$test['status']}] {$test['name']}\n";
            unset($test['name'], $test['status']);
            foreach ($test as $key => $value) {
                $content .= "  {$key}: {$value}\n";
            }
            $content .= "\n";
        }

        $passCount = count(array_filter($tests, fn ($t) => $t['status'] == 'PASS'));
        $totalTests = count($tests);
        $content .= "\nSummary: {$passCount}/{$totalTests} tests passed\n";

        file_put_contents($testFile, $content);

        $this->newLine();
        $this->info("📄 Test results saved to: {$testFile}");
    }

    protected function keepOnlyYemenData(): void
    {
        // Find Yemen by name
        $yemen = DB::table('countries')
            ->where('name', 'Yemen')
            ->orWhere('iso2', 'YE')
            ->orWhere('iso3', 'YEM')
            ->first();

        if (! $yemen) {
            $this->warn('  ⚠️  Yemen not found, skipping filter');

            return;
        }

        $yemenId = $yemen->id;

        $this->info("  Found Yemen with ID: {$yemenId}");

        // Get Yemen's states
        $yemenStates = DB::table('states')
            ->where('country_id', $yemenId)
            ->pluck('id')
            ->toArray();

        // Get Yemen's cities (cities that belong to Yemen's states)
        $yemenCities = DB::table('cities')
            ->whereIn('state_id', $yemenStates)
            ->pluck('id')
            ->toArray();

        // Count before deletion
        $countriesBefore = DB::table('countries')->count();
        $statesBefore = DB::table('states')->count();
        $citiesBefore = DB::table('cities')->count();

        // Delete countries except Yemen
        DB::table('countries')
            ->where('id', '!=', $yemenId)
            ->delete();

        // Delete states that don't belong to Yemen
        if (! empty($yemenStates)) {
            DB::table('states')
                ->whereNotIn('id', $yemenStates)
                ->delete();
        } else {
            // If Yemen has no states, delete all states
            DB::table('states')->delete();
        }

        // Delete cities that don't belong to Yemen's states
        if (! empty($yemenCities)) {
            DB::table('cities')
                ->whereNotIn('id', $yemenCities)
                ->delete();
        } else {
            // If Yemen has no cities, delete all cities
            DB::table('cities')->delete();
        }

        // Count after
        $countriesAfter = DB::table('countries')->count();
        $statesAfter = DB::table('states')->count();
        $citiesAfter = DB::table('cities')->count();

        $this->info("  Countries: {$countriesBefore} → {$countriesAfter}");
        $this->info("  States: {$statesBefore} → {$statesAfter}");
        $this->info("  Cities: {$citiesBefore} → {$citiesAfter}");
    }

    protected function truncateMigrationTables(): void
    {
        // Disable foreign key checks temporarily
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        // Truncate migration tables in correct order to respect foreign keys
        $tables = [
            'sales_order_events',
            'sales_orders',
            'ticket_actions',
            'ticket_report_signatures',
            'ticket_report_forms',
            'ticket_visits',
            'tickets',
            'product_serials',
            'products',
            'branchables',
            'employees',
            'legacy_user_ids',
            'stockers',
            'deliveries',
            'exhibitions',
            'sellers',
            'engineers',
            'branch_customer',
            'users',
            'branches',
            'customers',
            'organizations',
            'organization_types',
            'received_by_options',
            'media', // Media files - truncate after related tables
        ];

        foreach ($tables as $table) {
            try {
                DB::table($table)->truncate();
                $this->info("    ✓ Truncated {$table}");
            } catch (\Exception $e) {
                // Table might not exist or has dependencies
                // Continue with other tables
            }
        }

        // Re-enable foreign key checks
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        // Clean reports directory to prevent duplicate files
        $this->cleanReportsDirectory();
    }

    protected function cleanReportsDirectory(): void
    {
        $reportsPath = config('legacy_import.reports_output_path');

        if (! is_dir($reportsPath)) {
            return;
        }

        $this->info('  Cleaning reports directory...');

        $files = glob($reportsPath.'/*');
        $deleted = 0;

        foreach ($files as $file) {
            if (is_file($file)) {
                try {
                    unlink($file);
                    $deleted++;
                } catch (\Exception $e) {
                    // Continue if deletion fails
                }
            }
        }

        if ($deleted > 0) {
            $this->info("    ✓ Deleted {$deleted} files from reports directory");
        } else {
            $this->info('    ✓ Reports directory is already clean');
        }
    }

    protected function analyzeTicketStatuses(): array
    {
        $this->info('  Analyzing ticket statuses...');

        $totalTickets = DB::table('tickets')->count();
        $statusBreakdown = DB::table('tickets')
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        // Check for issues
        $issues = [];

        // 1. Tickets without engineer but not requested
        $issue1 = DB::table('tickets')
            ->whereNull('assigned_engineer_id')
            ->where('status', '!=', 'requested')
            ->count();
        if ($issue1 > 0) {
            $issues[] = "Tickets without engineer but not requested: {$issue1}";
        }

        // 2. Tickets with engineer but status requested
        $issue2 = DB::table('tickets')
            ->whereNotNull('assigned_engineer_id')
            ->where('status', 'requested')
            ->count();
        if ($issue2 > 0) {
            $issues[] = "Tickets with engineer but status requested: {$issue2}";
        }

        // 3. Tickets with accept status should have open visits
        $acceptTickets = DB::table('tickets')
            ->where('status', 'accept')
            ->pluck('id')
            ->toArray();

        $acceptWithoutOpenVisit = 0;
        foreach ($acceptTickets as $ticketId) {
            $hasOpenVisit = DB::table('ticket_visits')
                ->where('ticket_id', $ticketId)
                ->whereNull('ended_at')
                ->exists();
            if (! $hasOpenVisit) {
                $acceptWithoutOpenVisit++;
            }
        }
        if ($acceptWithoutOpenVisit > 0) {
            $issues[] = "Tickets with accept status but no open visit: {$acceptWithoutOpenVisit}";
        }

        // 4. Tickets with incomplete status should have job_completed = false
        $incompleteTickets = DB::table('tickets')
            ->where('status', 'incomplete')
            ->pluck('id')
            ->toArray();

        $incompleteWithCompleted = 0;
        foreach ($incompleteTickets as $ticketId) {
            $visit = DB::table('ticket_visits')
                ->where('ticket_id', $ticketId)
                ->orderBy('visit_no', 'desc')
                ->first();

            if ($visit) {
                $report = DB::table('ticket_report_forms')
                    ->where('ticket_visit_id', $visit->id)
                    ->first();

                if ($report && $report->job_completed) {
                    $incompleteWithCompleted++;
                }
            }
        }
        if ($incompleteWithCompleted > 0) {
            $issues[] = "Tickets with incomplete status but job_completed=true: {$incompleteWithCompleted}";
        }

        // 5. Tickets with complete status should have job_completed = true
        $completeTickets = DB::table('tickets')
            ->where('status', 'complete')
            ->pluck('id')
            ->toArray();

        $completeWithIncomplete = 0;
        foreach ($completeTickets as $ticketId) {
            $visit = DB::table('ticket_visits')
                ->where('ticket_id', $ticketId)
                ->orderBy('visit_no', 'desc')
                ->first();

            if ($visit) {
                $report = DB::table('ticket_report_forms')
                    ->where('ticket_visit_id', $visit->id)
                    ->first();

                if ($report && ! $report->job_completed) {
                    $completeWithIncomplete++;
                }
            }
        }
        if ($completeWithIncomplete > 0) {
            $issues[] = "Tickets with complete status but job_completed=false: {$completeWithIncomplete}";
        }

        $this->info("    Total tickets: {$totalTickets}");
        $this->info('    Status breakdown:');
        foreach ($statusBreakdown as $status => $count) {
            $this->info("      - {$status}: {$count}");
        }

        if (! empty($issues)) {
            $this->warn('    Found '.count($issues).' issues:');
            foreach ($issues as $issue) {
                $this->warn("      ⚠️  {$issue}");
            }
        } else {
            $this->info('    ✅ No issues found!');
        }

        return [
            'total_tickets' => $totalTickets,
            'status_breakdown' => $statusBreakdown,
            'issues' => $issues,
            'needs_fix' => ! empty($issues),
        ];
    }
}
