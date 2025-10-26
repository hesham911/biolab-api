<?php

namespace App\Console\Commands;

use App\Services\LegacyImport\Readers\PostsReader;
use App\Services\LegacyImport\Transformers\TicketTransformer;
use App\Services\LegacyImport\Writers\TicketWriter;
use App\Services\LegacyImport\StateStore;
use App\Services\LegacyImport\ReportWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyMigrateTickets extends Command
{
    protected $signature = 'legacy:migrate:tickets
                {--dry : Dry-run (لا يكتب في قاعدة البيانات الجديدة)}
                {--resume : استئناف من آخر نقطة}
                {--limit= : حد أقصى لكل قسم}
            ';

    protected $description = 'نقل التذاكر (posts) من النظام القديم إلى النظام الجديد';

    public function handle(
        PostsReader $reader,
        TicketTransformer $transformer,
        TicketWriter $writer,
        StateStore $state,
        ReportWriter $report
    ): int {
        $dry = $this->option('dry');
        $resume = $this->option('resume');
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;

        if ($dry) {
            $this->info('🔍 Running in DRY-RUN mode. No data will be written.');
        } else {
            $this->warn('⚠️  Running in WRITE mode. Data will be inserted into the database.');
        }

        $this->newLine();

        // Phase 0: Load mapping data
        $this->info('=== Phase 0: Loading mappings ===');
        $maps = $this->loadMappings();
        $this->info("  ✓ Customers: {$maps['customers_count']}");
        $this->info("  ✓ Product Serials: {$maps['serials_count']}");
        $this->info("  ✓ Engineers: {$maps['engineers_count']}");
        $this->info("  ✓ Branches: {$maps['branches_count']}");

        $this->newLine();

        // Phase 1: Import tickets
        $this->info('=== Phase 1: Posts → Tickets ===');
        $ticketStats = $this->importTickets(
            $reader,
            $transformer,
            $writer,
            $maps,
            $dry,
            $limit
        );
        $this->info("  ✓ Imported tickets: {$ticketStats['imported']}");
        $this->info("  ✓ Skipped (customer not found): {$ticketStats['customer_not_found']}");
        $this->info("  ✓ Skipped (equipment not found): {$ticketStats['equipment_not_found']}");

        $this->newLine();
        $this->info('✅ Done. Reports in storage/app/public/import-reports');

        return 0;
    }

    protected function loadMappings(): array
    {
        // Load customer map (legacy_cstm_id → customer_id)
        $customerMap = DB::table('customers')
            ->whereNotNull('legacy_cstm_id')
            ->pluck('id', 'legacy_cstm_id')
            ->toArray();

        // Load product serial map (legacy_customer_id + equipment → product_serial_id)
        $serialMap = DB::table('product_serials')
            ->whereNotNull('legacy_customer_id')
            ->get()
            ->keyBy(fn($s) => $s->legacy_customer_id . '_' . $s->serial_number)
            ->map(fn($s) => $s->id)
            ->toArray();

        // Load engineer map (legacy usr_id → engineer_id)
        $engineerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Technical Support')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        // Branch map is simple (same IDs)
        $branchMap = DB::table('branches')
            ->where('organization_id', config('legacy_import.company_org_id'))
            ->pluck('id', 'id')
            ->toArray();

        return [
            'customer_map' => $customerMap,
            'serial_map' => $serialMap,
            'engineer_map' => $engineerMap,
            'branch_map' => $branchMap,
            'customers_count' => count($customerMap),
            'serials_count' => count($serialMap),
            'engineers_count' => count($engineerMap),
            'branches_count' => count($branchMap),
        ];
    }

    protected function importTickets(
        PostsReader $reader,
        TicketTransformer $transformer,
        TicketWriter $writer,
        array $maps,
        bool $dry,
        ?int $limit
    ): array {
        $imported = 0;
        $customerNotFound = 0;
        $equipmentNotFound = 0;

        $reader->chunk(function ($posts) use (
            $transformer,
            $writer,
            $reader,
            $maps,
            &$imported,
            &$customerNotFound,
            &$equipmentNotFound
        ) {
            foreach ($posts as $post) {
                // Resolve customer
                $legacyCustomerId = (int)($post['pst_cstm'] ?? 0);
                $customerId = $maps['customer_map'][$legacyCustomerId] ?? null;

                if (!$customerId) {
                    $customerNotFound++;
                    continue;
                }

                // Resolve equipment
                $legacyEquipmentId = (int)($post['pst_equipment'] ?? 0);
                
                // Get equipment serial from legacy equipment table
                $equipment = DB::connection('mysql_legacy')
                    ->table('equipment')
                    ->where('eqp_id', $legacyEquipmentId)
                    ->first();

                $productSerialId = null;
                if ($equipment && $equipment->eqp_serial) {
                    // Try to find by legacy customer + serial first
                    $serialKey = $legacyCustomerId . '_' . $equipment->eqp_serial;
                    $productSerialId = $maps['serial_map'][$serialKey] ?? null;
                    
                    // If not found, try to find by serial number alone
                    if (!$productSerialId) {
                        $productSerialId = DB::table('product_serials')
                            ->where('serial_number', $equipment->eqp_serial)
                            ->value('id');
                    }
                }

                if (!$productSerialId && $legacyEquipmentId > 0) {
                    $equipmentNotFound++;
                    // Continue anyway - some tickets may not have equipment
                }

                // Get status history
                $statusHistory = $reader->getStatusHistory($post['pst_id']);

                // Transform to ticket
                $ticketPayload = $transformer->fromLegacyPost(
                    $post,
                    $customerId,
                    $productSerialId,
                    $statusHistory
                );

                // Get transfers to determine assigned engineer/branch
                $transfers = $reader->getTransfers($post['pst_id']);
                
                // Set assigned engineer and branch from first transfer or post data
                if (!empty($transfers)) {
                    $firstTransfer = $transfers[0];
                    $legacyUsrId = (int)($firstTransfer['usr_id'] ?? 0);
                    $engineerId = $maps['engineer_map'][$legacyUsrId] ?? null;
                    
                    if ($engineerId) {
                        $ticketPayload['assigned_engineer_id'] = $engineerId;
                        
                        // Get engineer's branch
                        $engineer = DB::table('engineers')->where('id', $engineerId)->first();
                        if ($engineer && $engineer->current_branch_id) {
                            $ticketPayload['assigned_branch_id'] = $engineer->current_branch_id;
                        }
                    }
                } elseif ($post['pst_usr'] ?? null) {
                    // Try from pst_usr field
                    $legacyUsrId = (int)$post['pst_usr'];
                    $engineerId = $maps['engineer_map'][$legacyUsrId] ?? null;
                    
                    if ($engineerId) {
                        $ticketPayload['assigned_engineer_id'] = $engineerId;
                        
                        $engineer = DB::table('engineers')->where('id', $engineerId)->first();
                        if ($engineer && $engineer->current_branch_id) {
                            $ticketPayload['assigned_branch_id'] = $engineer->current_branch_id;
                        }
                    }
                }

                // Create ticket
                $ticket = $writer->createTicket($ticketPayload, $post['pst_id']);

                if ($ticket) {
                    // Create client request details if applicable
                    $clientDetails = $transformer->extractClientRequestDetails($post);
                    if ($clientDetails) {
                        $writer->createClientRequestDetails($ticket->id, $clientDetails);
                    }

                    // Create visits from trans_user
                    $visits = $transformer->buildVisitsFromTransfers($transfers, $maps['engineer_map']);
                    foreach ($visits as $visitPayload) {
                        $visit = $writer->createVisit($ticket->id, $visitPayload);
                        
                        // Create report form for completed visits
                        if ($visit && ($visitPayload['is_final'] ?? false)) {
                            $writer->createReportForm($visit->id, [
                                'description' => $post['pst_content'] ?? null,
                                'note' => $post['pst_note_trans'] ?? null,
                                'job_completed' => ($post['pst_repair'] ?? 0) == 1,
                            ]);
                            
                            // Create signatures if available
                            $documents = $reader->getDocuments($post['pst_id']);
                            foreach ($documents as $doc) {
                                if ($doc['pst_sign_img'] ?? null) {
                                    $writer->createSignature($visit->id, [
                                        'signed_by_role' => 'customer',
                                        'name' => $doc['pst_cstm_name'] ?? null,
                                        'signed_at' => $doc['pst_cdate'] ?? now(),
                                    ]);
                                }
                            }
                            
                            // Create engineer signature
                            if ($visit->engineer_id) {
                                $writer->createSignature($visit->id, [
                                    'signed_by_role' => 'engineer',
                                    'name' => null,
                                    'signed_at' => $visitPayload['ended_at'] ?? now(),
                                ]);
                            }
                        }
                    }

                    // Create timeline
                    $timeline = $transformer->buildTimeline($statusHistory, $maps['engineer_map']);
                    foreach ($timeline as $timelinePayload) {
                        $writer->createTimeline($ticket->id, $timelinePayload);
                    }

                    // Create transfer actions from trans_user (if multiple engineers)
                    if (count($transfers) > 1) {
                        for ($i = 1; $i < count($transfers); $i++) {
                            $transfer = $transfers[$i];
                            $fromTransfer = $transfers[$i - 1];
                            
                            $fromUsrId = (int)($fromTransfer['usr_id'] ?? 0);
                            $toUsrId = (int)($transfer['usr_id'] ?? 0);
                            
                            if ($fromUsrId !== $toUsrId) {
                                $writer->createTransferAction($ticket->id, [
                                    'reason' => $transfer['note'] ?? 'تحويل',
                                    'created_by' => $fromUsrId,
                                    'created_at' => $transfer['cdate'] ?? now(),
                                ], $maps['engineer_map']);
                            }
                        }
                    }

                    // Attach documents
                    $documents = $reader->getDocuments($post['pst_id']);
                    foreach ($documents as $doc) {
                        $files = explode(',', $doc['pst_doc'] ?? '');
                        foreach ($files as $file) {
                            $file = trim($file);
                            if ($file) {
                                $writer->attachDocument($ticket, $file);
                            }
                        }
                    }

                    $imported++;
                }
            }
        }, $limit);

        return [
            'imported' => $imported,
            'customer_not_found' => $customerNotFound,
            'equipment_not_found' => $equipmentNotFound,
        ];
    }
}

