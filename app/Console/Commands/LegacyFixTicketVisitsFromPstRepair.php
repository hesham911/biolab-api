<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\LegacyImport\Readers\PostsReader;
use App\Services\LegacyImport\Transformers\TicketTransformer;
use App\Services\LegacyImport\Writers\TicketWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixTicketVisitsFromPstRepair extends Command
{
    protected $signature = 'legacy:fix:ticket-visits-from-pst-repair
                            {--dry-run : Dry-run mode (no changes)}
                            {--limit= : Limit number of posts to process}';

    protected $description = 'Fix tickets that should be visits: Find posts with pst_repair != 0 and convert their tickets to visits on parent tickets';

    public function handle(
        PostsReader $reader,
        TicketTransformer $transformer,
        TicketWriter $writer
    ): int {
        $isDryRun = $this->option('dry-run');
        $limit = $this->option('limit') ? (int)$this->option('limit') : null;

        if ($isDryRun) {
            $this->info('🔍 Dry run mode - no changes will be made');
        }

        $this->info('🔍 Finding posts with pst_repair != 0...');

        // Load ticket map
        $ticketMapJson = DB::table('import_state')
            ->where('section', 'ticket_map')
            ->value('id_map');
        
        $ticketMap = $ticketMapJson ? json_decode($ticketMapJson, true) : [];
        $reverseMap = array_flip($ticketMap); // ticket_id => legacy_post_id

        // Load engineer map
        $engineerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Technical Support')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        // Get all posts with pst_repair != 0
        $query = DB::connection('mysql_legacy')
            ->table('post')
            ->where('pst_repair', '!=', 0)
            ->whereNotNull('pst_repair')
            ->orderBy('pst_id');

        if ($limit) {
            $query->limit($limit);
        }

        $posts = $query->get();
        $totalPosts = $posts->count();

        $this->info("Found {$totalPosts} posts with pst_repair != 0");
        $this->newLine();

        if ($totalPosts === 0) {
            $this->info('✅ No posts to fix!');
            return 0;
        }

        $fixed = 0;
        $skipped = 0;
        $errors = 0;

        $progressBar = $this->output->createProgressBar($totalPosts);
        $progressBar->start();

        foreach ($posts as $post) {
            try {
                $postId = (int)$post->pst_id;
                $pstRepair = (int)$post->pst_repair;

                // Find parent ticket (from pst_repair) - MUST exist
                $parentTicketId = $ticketMap[$pstRepair] ?? null;
                if (!$parentTicketId) {
                    // Parent ticket not migrated yet
                    $this->newLine();
                    $this->warn("⚠️  Post {$postId} references parent post {$pstRepair} which hasn't been migrated yet. Skipping.");
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                $parentTicket = Ticket::find($parentTicketId);
                if (!$parentTicket) {
                    // Parent ticket was deleted
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                // Check if this post was already migrated as a ticket (wrong)
                $currentTicketId = $ticketMap[$postId] ?? null;
                $currentTicket = null;
                
                if ($currentTicketId) {
                    $currentTicket = Ticket::find($currentTicketId);
                }

                // Get next visit number for parent ticket
                $maxVisitNo = DB::table('ticket_visits')
                    ->where('ticket_id', $parentTicket->id)
                    ->max('visit_no');
                $nextVisitNo = ($maxVisitNo ?? 0) + 1;

                // Get transfers and achievement report for this post
                $transfers = $reader->getTransfers($postId);
                $achievementReport = $reader->getAchievementReport($postId);
                $documents = $reader->getDocuments($postId);
                
                // Get completion timestamp from status history
                $statusHistory = $reader->getStatusHistory($postId);
                $completionTimestamp = null;
                foreach ($statusHistory as $entry) {
                    $status = (int)($entry['order_status'] ?? 0);
                    if ($status == 5) { // complete
                        $completionTimestamp = $entry['date_status'] ?? null;
                        break;
                    }
                }

                // Convert post to array format
                $postArray = (array)$post;

                // Build visit payload
                $visitPayload = $transformer->buildVisitFromPost(
                    $postArray,
                    $transfers,
                    $engineerMap,
                    $achievementReport,
                    $completionTimestamp,
                    $nextVisitNo
                );

                // If visit payload is null (no engineer), try to use parent ticket's engineer
                if (!$visitPayload) {
                    $parentEngineerId = $parentTicket->assigned_engineer_id;
                    if ($parentEngineerId) {
                        // Build visit payload manually with parent ticket's engineer
                        $postDate = $postArray['pst_cdate'] ?? now();
                        $startedAt = !empty($transfers) ? ($transfers[0]['cdate'] ?? $postDate) : $postDate;
                        $endedAt = null;
                        $isFinal = false;

                        if ($achievementReport !== null) {
                            $endedAt = $completionTimestamp ?? $startedAt;
                            $isFinal = true;
                        }

                        // Determine source from post type
                        $pstType = (int)($postArray['pst_type'] ?? 0);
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

                if (!$visitPayload) {
                    // Can't create visit without engineer
                    $skipped++;
                    $progressBar->advance();
                    continue;
                }

                if (!$isDryRun) {
                    DB::transaction(function () use (
                        $writer,
                        $parentTicket,
                        $currentTicket,
                        $visitPayload,
                        $achievementReport,
                        $documents,
                        $postArray,
                        $postId
                    ) {
                        // Create visit on parent ticket
                        $visit = $writer->createVisit($parentTicket->id, $visitPayload);

                        if ($visit) {
                            // Create report form if achievement_report exists
                            if ($achievementReport !== null) {
                                $jobCompleted = isset($achievementReport['ach_done']) 
                                    ? ($achievementReport['ach_done'] == 1) 
                                    : false;

                                $writer->createReportForm($visit->id, [
                                    'description' => $postArray['pst_content'] ?? null,
                                    'note' => $postArray['pst_note_trans'] ?? null,
                                    'job_completed' => $jobCompleted,
                                ]);
                            }

                            // Create signatures from documents
                            if (!empty($documents)) {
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
                                        'signed_by_role' => 'engineer',
                                        'name' => null,
                                        'signed_at' => $visitPayload['ended_at'] ?? now(),
                                    ]);
                                }
                            }

                            // Attach documents to visit
                            foreach ($documents as $doc) {
                                $files = explode(',', $doc['pst_doc'] ?? '');
                                foreach ($files as $file) {
                                    $file = trim($file);
                                    if ($file) {
                                        $writer->attachDocumentToVisit($visit, $file, 'report_pdf');
                                    }
                                }
                            }

                            // Read current ticket_map and visit_map inside transaction
                            $ticketMapJson = DB::table('import_state')
                                ->where('section', 'ticket_map')
                                ->value('id_map');
                            $ticketMap = $ticketMapJson ? json_decode($ticketMapJson, true) : [];
                            
                            $visitMapJson = DB::table('import_state')
                                ->where('section', 'visit_map')
                                ->value('id_map');
                            $visitMap = $visitMapJson ? json_decode($visitMapJson, true) : [];

                            // If this post was wrongly migrated as a ticket, delete it
                            if ($currentTicket) {
                                // Update ticket map to remove wrong mapping
                                unset($ticketMap[$postId]);
                                
                                // Delete wrong ticket (cascade will delete related visits, forms, etc.)
                                // We've already created the correct visit on parent ticket
                                $currentTicket->delete();
                            }
                            
                            // Add post to ticket_map to track that it was migrated as a visit
                            // Use parent ticket ID (positive) - this ensures the post is counted
                            // The fact that it's a visit is tracked by the visit itself
                            $ticketMap[$postId] = $parentTicket->id;
                            
                            // Also track in visit_map for reference
                            $visitMap[$postId] = $visit->id;
                            
                            // Update ticket map and visit map (must be done inside transaction)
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
            } catch (\Exception $e) {
                $errors++;
                $this->newLine();
                $this->error("❌ Error processing post {$post->pst_id}: {$e->getMessage()}");
            }

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->info("✅ Fix completed:");
        $this->info("   • Fixed (converted to visits): {$fixed}");
        $this->info("   • Skipped: {$skipped}");
        $this->info("   • Errors: {$errors}");

        return 0;
    }
}
