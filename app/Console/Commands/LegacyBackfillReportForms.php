<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyBackfillReportForms extends Command
{
    protected $signature = 'legacy:backfill:report-forms
                {--dry : Dry-run mode (no writes)}
                {--limit= : Limit number of tickets to process}
            ';

    protected $description = 'Backfill ticket_report_forms with missing fields from legacy achievement_report';

    public function handle(): int
    {
        $dry = $this->option('dry');
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;

        if ($dry) {
            $this->info('🔍 Running in DRY-RUN mode. No data will be written.');
        } else {
            $this->warn('⚠️  Running in WRITE mode. Report forms will be updated.');
        }

        $this->newLine();

        // Load mappings
        $this->info('=== Loading mappings ===');
        $maps = $this->loadMappings();
        $this->info("  ✓ Received by options (by sort): " . count($maps['received_by_options_by_sort']));
        $this->info("  ✓ Received by options (by name): " . count($maps['received_by_options_by_name']));

        $this->newLine();

        // Get ticket map
        $this->info('=== Loading ticket map ===');
        $ticketMapJson = DB::table('import_state')
            ->where('section', 'ticket_map')
            ->value('id_map');
        
        if (!$ticketMapJson) {
            $this->error('No ticket map found in import_state. Run legacy:migrate:tickets first.');
            return 1;
        }

        $ticketMap = json_decode($ticketMapJson, true);
        $totalTickets = count($ticketMap);
        $this->info("  ✓ Found {$totalTickets} migrated tickets");

        $this->newLine();

        // Process tickets
        $this->info('=== Processing tickets ===');
        $stats = $this->backfillReportForms($ticketMap, $maps, $dry, $limit);

        $this->newLine();
        $this->info('=== Summary ===');
        $this->info("  • Processed: {$stats['processed']}");
        $this->info("  • Updated: {$stats['updated']}");
        $this->info("  • Skipped (no achievement report): {$stats['no_achievement']}");
        $this->info("  • Skipped (no visit): {$stats['no_visit']}");
        $this->info("  • Skipped (no report form): {$stats['no_report_form']}");

        $this->newLine();
        $this->info('✅ Done.');

        return 0;
    }

    protected function loadMappings(): array
    {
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
            'received_by_options_by_sort' => $receivedByOptionsBySort,
            'received_by_options_by_name' => $receivedByOptionsByName,
        ];
    }

    protected function backfillReportForms(array $ticketMap, array $maps, bool $dry, ?int $limit): array
    {
        $processed = 0;
        $updated = 0;
        $noAchievement = 0;
        $noVisit = 0;
        $noReportForm = 0;

        $ticketsToProcess = $ticketMap;
        if ($limit) {
            $ticketsToProcess = array_slice($ticketMap, 0, $limit, true);
        }

        $progressBar = $this->output->createProgressBar(count($ticketsToProcess));
        $progressBar->start();

        foreach ($ticketsToProcess as $legacyPostId => $ticketId) {
            $processed++;

            // Get achievement_report from legacy
            $achievementReport = DB::connection('mysql_legacy')
                ->table('achievement_report')
                ->where('pst_id', $legacyPostId)
                ->first();

            if (!$achievementReport) {
                $noAchievement++;
                $progressBar->advance();
                continue;
            }

            $achievementReport = (array)$achievementReport;

            // Get post data for pst_content and pst_note_trans
            $post = DB::connection('mysql_legacy')
                ->table('post')
                ->where('pst_id', $legacyPostId)
                ->first();

            if (!$post) {
                $progressBar->advance();
                continue;
            }

            $post = (array)$post;

            // Find the ticket's last visit with a report form
            $visit = DB::table('ticket_visits')
                ->where('ticket_id', $ticketId)
                ->orderBy('visit_no', 'desc')
                ->first();

            if (!$visit) {
                $noVisit++;
                $progressBar->advance();
                continue;
            }

            // Check if report form exists
            $reportForm = DB::table('ticket_report_forms')
                ->where('ticket_visit_id', $visit->id)
                ->first();

            if (!$reportForm) {
                $noReportForm++;
                $progressBar->advance();
                continue;
            }

            // Build received_by IDs
            $receivedByIds = $this->buildReceivedByIds($achievementReport, $maps);

            // Build materials_used JSON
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

            // Build actions_taken JSON
            $actionsTaken = [];
            $action = trim($achievementReport['action'] ?? '');
            if ($action) {
                $actionsTaken[] = $action;
            }

            // Prepare update data
            // ach_work: 0 = not working, 1 = working, 2 = under test
            // Any other value (like 10) is treated as invalid and defaults to working (1)
            $updateData = [
                'job_completed' => (bool)($achievementReport['ach_done'] ?? false),
                'instrument_working' => match((int)($achievementReport['ach_work'] ?? 1)) {
                    0 => \App\Enum\InstrumentWorkingStatusEnum::NOT_WORKING,
                    1 => \App\Enum\InstrumentWorkingStatusEnum::WORKING,
                    2 => \App\Enum\InstrumentWorkingStatusEnum::UNDER_TEST,
                    default => \App\Enum\InstrumentWorkingStatusEnum::WORKING, // Invalid values (like 10) default to working
                },
                'alarm_code' => trim($achievementReport['alarmCode'] ?? '') ?: null,
                'alarm_description' => trim($achievementReport['alarmDesc'] ?? '') ?: null,
                'work_summary' => trim($achievementReport['description'] ?? '') ?: null,
                'action' => $action ?: null,
                'actions_taken' => !empty($actionsTaken) ? json_encode($actionsTaken) : null,
                'mat_no' => $matNo ?: null,
                'quantity' => $qty > 0 ? (int)$qty : null,
                'materials_used' => !empty($materialsUsed) ? json_encode($materialsUsed) : null,
                'received_by' => !empty($receivedByIds) ? json_encode($receivedByIds) : null,
                'note' => trim($achievementReport['achive_note'] ?? '') ?: ($reportForm->note ?? null),
                'updated_at' => now(),
            ];

            // Update report form
            if (!$dry) {
                DB::table('ticket_report_forms')
                    ->where('id', $reportForm->id)
                    ->update($updateData);
                $updated++;
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine();

        return [
            'processed' => $processed,
            'updated' => $updated,
            'no_achievement' => $noAchievement,
            'no_visit' => $noVisit,
            'no_report_form' => $noReportForm,
        ];
    }

    /**
     * Convert achievement_report types to received_by IDs
     */
    protected function buildReceivedByIds(array $achievementReport, array $maps): array
    {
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
}

