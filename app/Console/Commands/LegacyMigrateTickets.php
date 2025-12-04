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

        // Load received_by_options map (sort/type_id → received_by_option_id)
        $receivedByOptionsBySort = DB::table('received_by_options')
            ->pluck('id', 'sort')
            ->toArray();
        
        // Load received_by_options by name for fallback
        $receivedByOptionsByName = DB::table('received_by_options')
            ->get(['id', 'options_en', 'options_ar'])
            ->keyBy(fn($o) => strtolower(trim($o->options_en ?: $o->options_ar)))
            ->map(fn($o) => $o->id)
            ->toArray();

        return [
            'customer_map' => $customerMap,
            'serial_map' => $serialMap,
            'engineer_map' => $engineerMap,
            'branch_map' => $branchMap,
            'received_by_options_by_sort' => $receivedByOptionsBySort,
            'received_by_options_by_name' => $receivedByOptionsByName,
            'customers_count' => count($customerMap),
            'serials_count' => count($serialMap),
            'engineers_count' => count($engineerMap),
            'branches_count' => count($branchMap),
        ];
    }

    /**
     * Convert achievement_report types to received_by IDs
     */
    protected function buildReceivedByIds(?array $achievementReport, array $maps): array
    {
        if (!$achievementReport) {
            return [];
        }

        $receivedByIds = [];
        $typeFields = ['achive_type', 'achive_type1', 'achive_type2', 'achive_type3', 'achive_type4'];

        foreach ($typeFields as $field) {
            $typeId = (int)($achievementReport[$field] ?? 0);
            
            if ($typeId <= 0) {
                continue;
            }

            // Try by sort first
            if (isset($maps['received_by_options_by_sort'][$typeId])) {
                $receivedByIds[] = $maps['received_by_options_by_sort'][$typeId];
            } else {
                // Fallback: get type_name from legacy and match by name
                $typeName = DB::connection('mysql_legacy')
                    ->table('type_achievement')
                    ->where('type_id', $typeId)
                    ->value('type_name');
                
                if ($typeName) {
                    $key = strtolower(trim($typeName));
                    if (isset($maps['received_by_options_by_name'][$key])) {
                        $receivedByIds[] = $maps['received_by_options_by_name'][$key];
                    }
                }
            }
        }

        // Remove duplicates and return
        return array_values(array_unique($receivedByIds));
    }

    /**
     * Build full report form payload from achievement_report and post
     */
    protected function buildReportFormPayload(array $post, ?array $achievementReport, array $maps): array
    {
        if (!$achievementReport) {
            // Minimal payload when no achievement report
            return [
                'description' => $post['pst_content'] ?? null,
                'note' => $post['pst_note_trans'] ?? null,
                'job_completed' => false,
            ];
        }

        // Build received_by IDs from achievement types
        $receivedByIds = $this->buildReceivedByIds($achievementReport, $maps);

        // Build materials_used JSON from matNO, description, qty
        $materialsUsed = [];
        $matNo = trim($achievementReport['matNO'] ?? '');
        $matDescription = trim($achievementReport['description'] ?? '');
        $qty = $achievementReport['qty'] ?? 0;
        
        if ($matNo || $matDescription) {
            $materialsUsed[] = [
                'part_no' => $matNo ?: null,
                'description' => $matDescription ?: null,
                'qty' => $qty > 0 ? $qty : 1,
            ];
        }

        // Build actions_taken JSON from action field
        $actionsTaken = [];
        $action = trim($achievementReport['action'] ?? '');
        if ($action) {
            $actionsTaken[] = $action;
        }

        return [
            // Legacy compatibility fields
            'description' => $matDescription ?: ($post['pst_content'] ?? null),
            'note' => $achievementReport['achive_note'] ?: ($post['pst_note_trans'] ?? null),
            
            // Core fields from achievement_report
            // ach_work: 0 = not working, 1 = working, 2 = under test
            // Any other value (like 10) is treated as invalid and defaults to working (1)
            'job_completed' => (bool)($achievementReport['ach_done'] ?? false),
            'instrument_working' => match((int)($achievementReport['ach_work'] ?? 1)) {
                0 => \App\Enum\InstrumentWorkingStatusEnum::NOT_WORKING,
                1 => \App\Enum\InstrumentWorkingStatusEnum::WORKING,
                2 => \App\Enum\InstrumentWorkingStatusEnum::UNDER_TEST,
                default => \App\Enum\InstrumentWorkingStatusEnum::WORKING, // Invalid values (like 10) default to working
            },
            
            // Alarm/Problem details
            'alarm_code' => trim($achievementReport['alarmCode'] ?? '') ?: null,
            'alarm_description' => trim($achievementReport['alarmDesc'] ?? '') ?: null,
            
            // Work details
            'work_summary' => trim($achievementReport['description'] ?? '') ?: null,
            'action' => $action ?: null,
            'actions_taken' => !empty($actionsTaken) ? json_encode($actionsTaken) : null,
            
            // Materials
            'mat_no' => $matNo ?: null,
            'quantity' => $qty > 0 ? (int)$qty : null,
            'materials_used' => !empty($materialsUsed) ? json_encode($materialsUsed) : null,
            
            // Received by checklist
            'received_by' => !empty($receivedByIds) ? json_encode($receivedByIds) : null,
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
                if ($equipment) {
                    // Check if equipment has a serial number
                    $equipmentSerial = trim($equipment->eqp_serial ?? '');
                    
                    if ($equipmentSerial) {
                        // Try to find by legacy customer + serial first
                        $serialKey = $legacyCustomerId . '_' . $equipmentSerial;
                        $productSerialId = $maps['serial_map'][$serialKey] ?? null;
                        
                        // If not found, try to find by serial number alone
                        if (!$productSerialId) {
                            $productSerialId = DB::table('product_serials')
                                ->where('serial_number', $equipmentSerial)
                                ->value('id');
                        }
                    }
                    
                    // If no serial found and equipment has no serial, try generated serials
                    if (!$productSerialId) {
                        // First, try simple format: EQP_{eqp_id} (works for any customer)
                        $simpleSerial = 'EQP_' . $legacyEquipmentId;
                        $productSerialId = DB::table('product_serials')
                            ->where('serial_number', $simpleSerial)
                            ->value('id');
                        
                        // If still not found, try generated serial format: EQP_{eqp_id}_{customer_id}
                        // But also search for other customers who might have this equipment
                        if (!$productSerialId) {
                            $generatedSerial = 'EQP_' . $legacyEquipmentId . '_' . $legacyCustomerId;
                            $serialKey = $legacyCustomerId . '_' . $generatedSerial;
                            $productSerialId = $maps['serial_map'][$serialKey] ?? null;
                            
                            // If still not found, try by serial number alone
                            if (!$productSerialId) {
                                $productSerialId = DB::table('product_serials')
                                    ->where('serial_number', $generatedSerial)
                                    ->value('id');
                            }
                            
                            // If still not found, search for any serial with EQP_{eqp_id}_ pattern
                            // This handles cases where equipment is linked to different customer in cstm_equipment
                            if (!$productSerialId) {
                                $productSerialId = DB::table('product_serials')
                                    ->where('serial_number', 'LIKE', 'EQP_' . $legacyEquipmentId . '_%')
                                    ->value('id');
                            }
                        }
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

                // Get achievement report and documents for status determination
                $achievementReport = $reader->getAchievementReport($post['pst_id']);
                $documents = $reader->getDocuments($post['pst_id']);
                
                // Get completion timestamp from ach_date or statusHistory
                $completionTimestamp = null;
                if ($achievementReport && isset($achievementReport['ach_date'])) {
                    $completionTimestamp = $achievementReport['ach_date'];
                } else {
                    foreach ($statusHistory as $entry) {
                        $status = (int)($entry['order_status'] ?? 0);
                        if ($status == 5) { // complete
                            $completionTimestamp = $entry['date_status'] ?? null;
                            break;
                        }
                    }
                }

                // Check if this post is a visit to existing ticket (pst_repair != 0)
                $pstRepair = (int)($post['pst_repair'] ?? 0);
                $existingTicket = null;
                $shouldCreateNewTicket = true;

                if ($pstRepair > 0) {
                    // This post is a visit to existing ticket
                    // Find the ticket translated from pst_repair
                    $existingTicket = $writer->findTicketByLegacyPostId($pstRepair);
                    
                    if ($existingTicket) {
                        $shouldCreateNewTicket = false;
                        $ticket = $existingTicket;
                    } else {
                        // Parent ticket not found yet - might be processed later
                        // For now, create new ticket as fallback
                        $this->warn("⚠️  Post {$post['pst_id']} references parent post {$pstRepair} which hasn't been migrated yet. Creating new ticket as fallback.");
                    }
                }

                // Create ticket if needed
                if ($shouldCreateNewTicket) {
                    $ticket = $writer->createTicket($ticketPayload, $post['pst_id']);
                }

                if ($ticket) {
                    // Create client request details if applicable (only for new tickets)
                    if ($shouldCreateNewTicket) {
                        $clientDetails = $transformer->extractClientRequestDetails($post);
                        if ($clientDetails) {
                            $writer->createClientRequestDetails($ticket->id, $clientDetails);
                        }
                    }

                    // Determine visit number if adding to existing ticket
                    $nextVisitNo = 1;
                    if (!$shouldCreateNewTicket && $ticket) {
                        // Get next visit number for existing ticket
                        $maxVisitNo = DB::table('ticket_visits')
                            ->where('ticket_id', $ticket->id)
                            ->max('visit_no');
                        $nextVisitNo = ($maxVisitNo ?? 0) + 1;
                    }

                    // Create visit from post data (one visit per post)
                    // If ticket is existing (from pst_repair), use single visit
                    // Otherwise, use visits from transfers
                    if (!$shouldCreateNewTicket && $existingTicket) {
                        // This is a visit to existing ticket - create single visit
                        $visitPayload = $transformer->buildVisitFromPost(
                            $post,
                            $transfers,
                            $maps['engineer_map'],
                            $achievementReport,
                            $completionTimestamp,
                            $nextVisitNo
                        );
                        
                        $visitPayloads = $visitPayload ? [$visitPayload] : [];
                    } else {
                        // New ticket - create visits from transfers
                        $visitPayloads = $transformer->buildVisitsFromTransfers(
                            $transfers,
                            $maps['engineer_map'],
                            $achievementReport,
                            $documents,
                            $completionTimestamp
                        );
                    }
                    
                    $createdVisits = [];
                    $totalVisits = count($visitPayloads);
                    
                    // If no visits from transfers and ticket is new, try to create visit from post
                    if (empty($visitPayloads) && $shouldCreateNewTicket) {
                        $visitPayload = $transformer->buildVisitFromPost(
                            $post,
                            $transfers,
                            $maps['engineer_map'],
                            $achievementReport,
                            $completionTimestamp,
                            1
                        );
                        
                        if ($visitPayload) {
                            $visitPayloads = [$visitPayload];
                            $totalVisits = 1;
                        }
                    }
                    
                    foreach ($visitPayloads as $index => $visitPayload) {
                        $visit = $writer->createVisit($ticket->id, $visitPayload);
                        
                        if ($visit) {
                            $createdVisits[] = $visit;
                            $isLastVisit = ($index === $totalVisits - 1);
                            
                            // Create report form if achievement_report exists (for last visit or if is_final)
                            $shouldCreateReport = ($achievementReport !== null) && 
                                (($visitPayload['is_final'] ?? false) || $isLastVisit);
                            
                            if ($shouldCreateReport) {
                                // Build comprehensive report form payload
                                $reportFormPayload = $this->buildReportFormPayload($post, $achievementReport, $maps);
                                $writer->createReportForm($visit->id, $reportFormPayload);
                            }
                            
                            // Create signatures if available (for last visit if documents exist)
                            if ($isLastVisit && !empty($documents)) {
                                foreach ($documents as $doc) {
                                    if ($doc['pst_sign_img'] ?? null) {
                                        $writer->createSignature($visit->id, [
                                            'signed_by_role' => 'customer',
                                            'name' => $doc['pst_cstm_name'] ?? null,
                                            'signed_at' => $doc['pst_cdate'] ?? now(),
                                        ]);
                                    }
                                }
                                
                                // Create engineer signature if achievement_report exists
                                if ($achievementReport && $visit->engineer_id) {
                                    $writer->createSignature($visit->id, [
                                        'signed_by_role' => 'engineer',
                                        'name' => null,
                                        'signed_at' => $visitPayload['ended_at'] ?? now(),
                                    ]);
                                }
                            }
                        }
                    }

                    // Reload ticket with visits to determine correct status
                    $ticket->refresh();
                    $ticket->load(['visits', 'visits.reportForm', 'visits.signatures', 'visits.engineer']);

                    // Update assigned_engineer_id and assigned_branch_id from visits if missing
                    if (!$ticket->assigned_engineer_id && $ticket->visits->isNotEmpty()) {
                        $firstVisit = $ticket->visits->sortBy('visit_no')->first();
                        if ($firstVisit && $firstVisit->engineer_id) {
                            $ticket->assigned_engineer_id = $firstVisit->engineer_id;
                            
                            // Get engineer's branch
                            $engineer = DB::table('engineers')->where('id', $firstVisit->engineer_id)->first();
                            if ($engineer && $engineer->current_branch_id) {
                                $ticket->assigned_branch_id = $engineer->current_branch_id;
                            }
                            
                            $ticket->save();
                        }
                    } elseif ($ticket->assigned_engineer_id && !$ticket->assigned_branch_id) {
                        // If engineer exists but branch is missing, get from engineer
                        $engineer = DB::table('engineers')->where('id', $ticket->assigned_engineer_id)->first();
                        if ($engineer && $engineer->current_branch_id) {
                            $ticket->assigned_branch_id = $engineer->current_branch_id;
                            $ticket->save();
                        }
                    }

                    // Determine correct status based on actual visits from database
                    $correctStatus = $transformer->determineCorrectStatusFromActualData($ticket);

                    // Update ticket status if different
                    if ($ticket->status->value !== $correctStatus) {
                        $ticket->status = \App\Enum\TicketStatusEnum::from($correctStatus);
                        $ticket->save();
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

                    // Attach documents to last visit with report (or last visit if no report)
                    // Documents should be attached to visit, not ticket
                    $targetVisit = null;
                    if (!empty($createdVisits)) {
                        // Reload visits with reportForm relationship
                        foreach ($createdVisits as $visit) {
                            $visit->load('reportForm');
                        }
                        
                        // Find visit with report form (preferred)
                        foreach ($createdVisits as $visit) {
                            if ($visit->reportForm) {
                                $targetVisit = $visit;
                                break;
                            }
                        }
                        // If no visit with report, use last visit
                        if (!$targetVisit) {
                            $targetVisit = $createdVisits[count($createdVisits) - 1];
                        }
                    }
                    
                    // Attach documents to visit (already loaded above)
                    if ($targetVisit) {
                        foreach ($documents as $doc) {
                            $files = explode(',', $doc['pst_doc'] ?? '');
                            foreach ($files as $file) {
                                $file = trim($file);
                                if ($file) {
                                    $writer->attachDocumentToVisit($targetVisit, $file, 'report_pdf');
                                }
                            }
                        }
                    }

                    // Attach images to ticket (pst_img from post table)
                    $images = array_filter(array_map('trim', explode(',', $post['pst_img'] ?? '')));
                    foreach ($images as $img) {
                        if ($img) {
                            $writer->attachDocument($ticket, $img, 'attachments');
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

