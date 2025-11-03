<?php

namespace App\Console\Commands;

use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixTicketEngineers extends Command
{
    protected $signature = 'legacy:fix:ticket-engineers 
                            {--dry : Dry-run mode (no changes)}
                            {--limit= : Limit number of tickets to process}';

    protected $description = 'Fix tickets without engineer by assigning them from legacy data (pst_usr or trans_user)';

    public function handle()
    {
        $dry = $this->option('dry');
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        if ($dry) {
            $this->warn('⚠️  DRY-RUN MODE - No changes will be made');
        }

        $this->info('🔍 Finding tickets without engineer...');

        // Get tickets without engineer
        $query = Ticket::whereNull('assigned_engineer_id')
            ->orWhere('assigned_engineer_id', 0);

        if ($limit) {
            $query->limit($limit);
        }

        $tickets = $query->get(['id']);
        $totalTickets = $tickets->count();

        $this->info("   Found {$totalTickets} tickets without engineer");

        if ($totalTickets === 0) {
            $this->info('✅ No tickets to fix!');
            return 0;
        }

        // Load ticket map
        $map = DB::table('import_state')
            ->where('section', 'ticket_map')
            ->value('id_map');
        
        $ticketMap = json_decode($map, true);
        $reverseMap = array_flip($ticketMap);

        // Load engineer map
        $engineerMap = DB::table('legacy_user_ids')
            ->where('legacy_job_type', 'Technical Support')
            ->pluck('userable_id', 'legacy_usr_id')
            ->toArray();

        $this->info("   Loaded " . count($engineerMap) . " engineers from map");

        $fixed = 0;
        $skipped = 0;
        $errors = 0;

        $this->newLine();
        $this->info('🔧 Processing tickets...');

        $bar = $this->output->createProgressBar($totalTickets);
        $bar->start();

        foreach ($tickets as $ticket) {
            try {
                $legacyId = $reverseMap[$ticket->id] ?? null;
                if (!$legacyId) {
                    $skipped++;
                    $bar->advance();
                    continue;
                }

                // Check post data
                $post = DB::connection('mysql_legacy')
                    ->table('post')
                    ->where('pst_id', $legacyId)
                    ->first();

                if (!$post) {
                    $skipped++;
                    $bar->advance();
                    continue;
                }

                $pstUsr = $post && ($post->pst_usr ?? 0) > 0 ? $post->pst_usr : null;

                // Check transfers
                $transfers = DB::connection('mysql_legacy')
                    ->table('trans_user')
                    ->where('pst_id', $legacyId)
                    ->orderBy('cdate')
                    ->get(['usr_id']);

                // Determine usr_id to use
                $usrIdToCheck = null;
                if ($transfers->count() > 0) {
                    $usrIdToCheck = $transfers->first()->usr_id;
                } elseif ($pstUsr) {
                    $usrIdToCheck = $pstUsr;
                }

                // If we found a usr_id, check if it's an engineer
                if ($usrIdToCheck) {
                    $engineerId = $engineerMap[$usrIdToCheck] ?? null;

                    if ($engineerId) {
                        // Get engineer's branch
                        $engineer = DB::table('engineers')
                            ->where('id', $engineerId)
                            ->first();

                        $branchId = null;
                        if ($engineer && $engineer->current_branch_id) {
                            $branchId = $engineer->current_branch_id;
                        }

                        // Update ticket
                        if (!$dry) {
                            DB::table('tickets')
                                ->where('id', $ticket->id)
                                ->update([
                                    'assigned_engineer_id' => $engineerId,
                                    'assigned_branch_id' => $branchId,
                                    'updated_at' => now(),
                                ]);
                        }

                        $fixed++;
                    } else {
                        $skipped++;
                    }
                } else {
                    $skipped++;
                }
            } catch (\Exception $e) {
                $errors++;
                if ($this->option('verbose')) {
                    $this->error("   Error processing ticket {$ticket->id}: {$e->getMessage()}");
                }
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        // Summary
        $this->info('📊 Summary:');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info("   Total tickets processed: {$totalTickets}");
        $this->info("   ✓ Fixed: {$fixed}");
        $this->info("   ⊘ Skipped (no engineer in legacy): {$skipped}");
        
        if ($errors > 0) {
            $this->warn("   ✗ Errors: {$errors}");
        }

        if (!$dry && $fixed > 0) {
            $this->newLine();
            $this->info("✅ Successfully fixed {$fixed} tickets!");
        } elseif ($dry && $fixed > 0) {
            $this->newLine();
            $this->warn("⚠️  DRY-RUN: Would fix {$fixed} tickets");
        } else {
            $this->newLine();
            $this->info("ℹ️  No tickets needed fixing (all are normal 'requested' status)");
        }

        return 0;
    }
}

