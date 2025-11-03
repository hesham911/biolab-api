<?php

namespace App\Console\Commands;

use App\Enum\TicketStatusEnum;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class LegacyFixTicketsComprehensive extends Command
{
    protected $signature = 'legacy:fix:tickets:comprehensive
                {--dry : Dry-run mode (لا يكتب في قاعدة البيانات)}
                {--fix-status : إصلاح الـ status فقط}
                {--fix-visits : إصلاح الـ visits فقط}
                {--all : إصلاح كل شيء}
                {--batch-size=100 : حجم الـ batch للتذاكر}
                {--visit-batch-size=500 : حجم الـ batch للـ visits}';
    
    protected $description = 'إصلاح شامل للتذاكر المنقولة - إصلاح status و visits';

    private int $ticketBatchSize = 100;
    private int $visitBatchSize = 500;
    private bool $dryRun = false;
    private int $timelineEntriesCreated = 0;

    public function handle(): int
    {
        $this->dryRun = $this->option('dry');
        $this->ticketBatchSize = (int)($this->option('batch-size') ?? 100);
        $this->visitBatchSize = (int)($this->option('visit-batch-size') ?? 500);
        $fixAll = $this->option('all');

        if ($this->dryRun) {
            $this->warn('⚠️  Running in DRY-RUN mode. No data will be written.');
        } else {
            $this->warn('⚠️  Running in WRITE mode. Data will be modified!');
            $this->warn('⚠️  Make sure you have a backup before proceeding!');
            
            if (!$this->confirm('Do you have a backup and want to continue?', false)) {
                $this->info('Aborted. Please run with --dry first to see what will be changed.');
                return 1;
            }
        }

        $this->newLine();

        // Impact Preview
        $this->info('=== Impact Preview ===');
        $this->showImpactPreview();
        
        if ($this->dryRun) {
            $this->newLine();
            $this->info('This is a DRY-RUN. Run without --dry to apply changes.');
            return 0;
        }

        $this->newLine();
        
        // Fix 1 & 2: Status fixes
        if ($fixAll || $this->option('fix-status')) {
            $this->info('=== Fix 1 & 2: Status Corrections ===');
            $this->fixStatusIssues();
        }

        // Fix 3, 4, 5: Visit fixes
        if ($fixAll || $this->option('fix-visits')) {
            $this->newLine();
            $this->info('=== Fix 3, 4, 5: Visit Closures ===');
            $this->fixVisitIssues();
        }

        // Validation
        $this->newLine();
        $this->info('=== Validation ===');
        $this->validateFixes();

        $this->newLine();
        $this->info("✅ Done! Timeline entries created: {$this->timelineEntriesCreated}");

        return 0;
    }

    protected function showImpactPreview(): void
    {
        // Fix 1: requested with engineer
        $fix1Count = DB::table('tickets')
            ->where('status', 'requested')
            ->whereNotNull('assigned_engineer_id')
            ->count();
        $this->info("  • Fix 1: {$fix1Count} tickets will change from 'requested' to 'assign'");

        // Fix 2: assign with accepted_at
        $fix2Count = DB::table('tickets')
            ->where('status', 'assign')
            ->whereNotNull('accepted_at')
            ->count();
        $this->info("  • Fix 2: {$fix2Count} tickets will change from 'assign' to 'accept'");

        // Fix 3: open visits in completed tickets
        $fix3Count = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->whereNull('tv.ended_at')
            ->whereIn('t.status', ['complete', 'need_signature'])
            ->count();
        $this->info("  • Fix 3: {$fix3Count} visits will be closed in completed tickets");

        // Fix 4: multiple open visits
        $fix4Count = DB::table('tickets as t')
            ->select('t.id', DB::raw('count(tv.id) as open_visits_count'))
            ->join('ticket_visits as tv', 't.id', '=', 'tv.ticket_id')
            ->whereNull('tv.ended_at')
            ->groupBy('t.id')
            ->havingRaw('count(tv.id) > 1')
            ->count();
        $this->info("  • Fix 4: {$fix4Count} tickets with multiple open visits will be fixed");

        // Fix 5: open visits in assign status
        $fix5Count = DB::table('tickets as t')
            ->where('t.status', 'assign')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ticket_visits')
                    ->whereColumn('ticket_visits.ticket_id', 't.id')
                    ->whereNull('ticket_visits.ended_at');
            })
            ->count();
        $this->info("  • Fix 5: {$fix5Count} tickets in 'assign' status with open visits will be fixed");
    }

    protected function fixStatusIssues(): void
    {
        // Fix 1: requested with assigned_engineer_id → assign
        $this->info('  Fix 1: requested → assign');
        $fixed1 = $this->fixRequestedToAssign();
        $this->info("    ✓ Fixed {$fixed1} tickets");

        // Fix 2: assign with accepted_at → accept
        $this->info('  Fix 2: assign → accept');
        $fixed2 = $this->fixAssignToAccept();
        $this->info("    ✓ Fixed {$fixed2} tickets");
    }

    protected function fixRequestedToAssign(): int
    {
        $query = DB::table('tickets')
            ->where('status', 'requested')
            ->whereNotNull('assigned_engineer_id');

        $total = $query->count();
        $fixed = 0;

        if ($total === 0) {
            return 0;
        }

        $this->info("    Processing {$total} tickets in batches of {$this->ticketBatchSize}...");

        // Process in chunks to avoid memory issues
        $query->orderBy('id')->chunk($this->ticketBatchSize, function ($tickets) use (&$fixed) {
            if ($this->dryRun) {
                $fixed += $tickets->count();
                return;
            }

            foreach ($tickets as $ticket) {
                DB::transaction(function () use ($ticket, &$fixed) {
                    // Re-check status in case it was already updated
                    $currentTicket = DB::table('tickets')->where('id', $ticket->id)->first();
                    
                    if (!$currentTicket || $currentTicket->status !== 'requested' || !$currentTicket->assigned_engineer_id) {
                        return; // Already fixed or doesn't need fixing
                    }

                    $oldStatus = 'requested';
                    $newStatus = 'assign';

                    // Preserve original assigned_at or use created_at
                    $assignedAt = $currentTicket->assigned_at ?? $currentTicket->created_at;

                    // Ensure assigned_at is not before requested_at
                    if ($currentTicket->requested_at && $assignedAt < $currentTicket->requested_at) {
                        $assignedAt = $currentTicket->requested_at;
                    }

                    // Update ticket
                    DB::table('tickets')
                        ->where('id', $currentTicket->id)
                        ->where('status', 'requested') // Double check status
                        ->whereNotNull('assigned_engineer_id')
                        ->update([
                            'status' => $newStatus,
                            'assigned_at' => $assignedAt,
                            'updated_at' => now(),
                        ]);

                    // Only create timeline if update was successful
                    $updated = DB::table('tickets')
                        ->where('id', $currentTicket->id)
                        ->where('status', $newStatus)
                        ->exists();

                    if ($updated) {
                        // Create timeline entry
                        $this->createTimelineEntry(
                            $currentTicket->id,
                            $oldStatus,
                            $newStatus,
                            'Legacy data fix - status corrected (requested → assign)'
                        );

                        $fixed++;
                    }
                });
            }
        });

        return $fixed;
    }

    protected function fixAssignToAccept(): int
    {
        $query = DB::table('tickets')
            ->where('status', 'assign')
            ->whereNotNull('accepted_at');

        $total = $query->count();
        $fixed = 0;

        if ($total === 0) {
            return 0;
        }

        if ($this->dryRun) {
            return $total;
        }

        $query->orderBy('id')->chunk($this->ticketBatchSize, function ($tickets) use (&$fixed) {
            foreach ($tickets as $ticket) {
                DB::transaction(function () use ($ticket, &$fixed) {
                    // Re-check status in case it was already updated
                    $currentTicket = DB::table('tickets')->where('id', $ticket->id)->first();
                    
                    if (!$currentTicket || $currentTicket->status !== 'assign' || !$currentTicket->accepted_at) {
                        return; // Already fixed or doesn't need fixing
                    }

                    $oldStatus = 'assign';
                    $newStatus = 'accept';

                    // Update ticket
                    $updated = DB::table('tickets')
                        ->where('id', $currentTicket->id)
                        ->where('status', 'assign')
                        ->whereNotNull('accepted_at')
                        ->update([
                            'status' => $newStatus,
                            'updated_at' => now(),
                        ]);

                    if ($updated > 0) {
                        // Create timeline entry
                        $this->createTimelineEntry(
                            $currentTicket->id,
                            $oldStatus,
                            $newStatus,
                            'Legacy data fix - status corrected (assign → accept)'
                        );

                        $fixed++;
                    }
                });
            }
        });

        return $fixed;
    }

    protected function fixVisitIssues(): void
    {
        // Fix 3: Close visits in completed tickets
        $this->info('  Fix 3: Close visits in completed tickets');
        $fixed3 = $this->fixVisitsInCompletedTickets();
        $this->info("    ✓ Closed {$fixed3} visits");

        // Fix 4 & 5: Close multiple open visits
        $this->info('  Fix 4 & 5: Close multiple open visits');
        $fixed45 = $this->fixMultipleOpenVisits();
        $this->info("    ✓ Fixed {$fixed45} tickets");
    }

    protected function fixVisitsInCompletedTickets(): int
    {
        $query = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->whereNull('tv.ended_at')
            ->whereIn('t.status', ['complete', 'need_signature'])
            ->select('tv.id', 'tv.ticket_id', 'tv.visit_no', 'tv.started_at', 
                     't.completed_at', 't.report_submitted_at', 't.accepted_at', 't.status');

        $total = $query->count();
        $fixed = 0;

        if ($total === 0) {
            return 0;
        }

        $this->info("    Processing {$total} visits in batches of {$this->visitBatchSize}...");

        if ($this->dryRun) {
            return $total;
        }

        $query->orderBy('tv.id')->chunk($this->visitBatchSize, function ($visits) use (&$fixed) {
            foreach ($visits as $visit) {
                DB::transaction(function () use ($visit, &$fixed) {
                    // Re-check if visit is still open
                    $currentVisit = DB::table('ticket_visits')->where('id', $visit->id)->first();
                    if (!$currentVisit || $currentVisit->ended_at) {
                        return; // Already closed
                    }

                    // Re-check ticket status
                    $ticket = DB::table('tickets')->where('id', $visit->ticket_id)->first();
                    if (!$ticket || !in_array($ticket->status, ['complete', 'need_signature'])) {
                        return; // Ticket is not in completed state
                    }

                    // Use completed_at, report_submitted_at, or accepted_at as ended_at
                    $endedAt = null;
                    if ($ticket->completed_at) {
                        $endedAt = $ticket->completed_at;
                    } elseif ($ticket->report_submitted_at) {
                        $endedAt = $ticket->report_submitted_at;
                    } elseif ($ticket->accepted_at) {
                        $endedAt = $ticket->accepted_at;
                    } else {
                        $endedAt = now();
                    }

                    // Ensure ended_at >= started_at
                    if ($currentVisit->started_at && $endedAt < $currentVisit->started_at) {
                        $endedAt = $currentVisit->started_at;
                    }

                    // Check if this is the last visit for this ticket
                    $maxVisitNo = DB::table('ticket_visits')
                        ->where('ticket_id', $visit->ticket_id)
                        ->max('visit_no');

                    $isFinal = ($currentVisit->visit_no == $maxVisitNo) && ($ticket->status === 'complete');

                    // Update visit
                    $updated = DB::table('ticket_visits')
                        ->where('id', $visit->id)
                        ->whereNull('ended_at')
                        ->update([
                            'ended_at' => $endedAt,
                            'is_final' => $isFinal,
                            'updated_at' => now(),
                        ]);

                    if ($updated > 0) {
                        $fixed++;
                    }
                });
            }
        });

        return $fixed;
    }

    protected function fixMultipleOpenVisits(): int
    {
        // Get tickets with multiple open visits (Fix 4)
        $ticketsWithMultiple = DB::table('tickets as t')
            ->select('t.id', 't.status', DB::raw('count(tv.id) as open_visits_count'))
            ->join('ticket_visits as tv', 't.id', '=', 'tv.ticket_id')
            ->whereNull('tv.ended_at')
            ->groupBy('t.id', 't.status')
            ->havingRaw('count(tv.id) > 1')
            ->get();

        // Get tickets in assign status with open visits (Fix 5)
        // For assign tickets, we should change status to accept (since there's an open visit)
        // OR close the visit if ticket shouldn't be accepted
        $ticketsInAssign = DB::table('tickets as t')
            ->where('t.status', 'assign')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ticket_visits')
                    ->whereColumn('ticket_visits.ticket_id', 't.id')
                    ->whereNull('ticket_visits.ended_at');
            })
            ->select('t.id', 't.status', 't.accepted_at')
            ->get();

        $fixed = 0;

        // Fix 4: Close multiple open visits (keep last one open)
        $totalMultiple = $ticketsWithMultiple->count();
        if ($totalMultiple > 0) {
            $this->info("    Fix 4: Processing {$totalMultiple} tickets with multiple open visits...");
            
            if (!$this->dryRun) {
                foreach ($ticketsWithMultiple as $ticketInfo) {
                    DB::transaction(function () use ($ticketInfo, &$fixed) {
                        // Get all open visits for this ticket ordered by visit_no
                        $openVisits = DB::table('ticket_visits')
                            ->where('ticket_id', $ticketInfo->id)
                            ->whereNull('ended_at')
                            ->orderBy('visit_no')
                            ->get();

                        if ($openVisits->count() <= 1) {
                            return;
                        }

                        // Keep the last visit open, close all others
                        $visitsToClose = $openVisits->slice(0, -1);
                        $lastVisit = $openVisits->last();
                        $ticket = DB::table('tickets')->where('id', $ticketInfo->id)->first();

                        foreach ($visitsToClose as $visit) {
                            // Use started_at of next visit as ended_at
                            $nextVisit = $openVisits->firstWhere('visit_no', '>', $visit->visit_no);
                            
                            $endedAt = null;
                            if ($nextVisit && $nextVisit->started_at) {
                                $endedAt = $nextVisit->started_at;
                            } elseif ($lastVisit && $lastVisit->started_at) {
                                $endedAt = $lastVisit->started_at;
                            } elseif ($ticket && $ticket->accepted_at) {
                                $endedAt = $ticket->accepted_at;
                            } else {
                                $endedAt = $visit->started_at ?? now();
                            }

                            if ($visit->started_at && $endedAt < $visit->started_at) {
                                $endedAt = $visit->started_at;
                            }

                            DB::table('ticket_visits')
                                ->where('id', $visit->id)
                                ->whereNull('ended_at')
                                ->update([
                                    'ended_at' => $endedAt,
                                    'updated_at' => now(),
                                ]);
                        }

                        $fixed++;
                    });
                }
            } else {
                $fixed += $totalMultiple;
            }
        }

        // Fix 5: For assign tickets with open visits, change status to accept
        // (since having an open visit means the ticket was accepted)
        $totalAssign = $ticketsInAssign->count();
        if ($totalAssign > 0) {
            $this->info("    Fix 5: Processing {$totalAssign} tickets in 'assign' status with open visits...");
            
            if (!$this->dryRun) {
                foreach ($ticketsInAssign as $ticketInfo) {
                    DB::transaction(function () use ($ticketInfo, &$fixed) {
                        // Re-check ticket
                        $ticket = DB::table('tickets')
                            ->where('id', $ticketInfo->id)
                            ->where('status', 'assign')
                            ->first();
                        
                        if (!$ticket) {
                            return; // Already fixed
                        }

                        // Check if visit still exists
                        $hasOpenVisit = DB::table('ticket_visits')
                            ->where('ticket_id', $ticket->id)
                            ->whereNull('ended_at')
                            ->exists();

                        if (!$hasOpenVisit) {
                            return; // Visit was closed
                        }

                        // If ticket has open visit, it should be in 'accept' status
                        // Change status to accept and set accepted_at if not set
                        $acceptedAt = $ticket->accepted_at ?? $ticket->assigned_at ?? now();

                        DB::table('tickets')
                            ->where('id', $ticket->id)
                            ->where('status', 'assign')
                            ->update([
                                'status' => 'accept',
                                'accepted_at' => $acceptedAt,
                                'updated_at' => now(),
                            ]);

                        // Create timeline entry
                        $this->createTimelineEntry(
                            $ticket->id,
                            'assign',
                            'accept',
                            'Legacy data fix - status corrected (assign → accept, had open visit)'
                        );

                        $fixed++;
                    });
                }
            } else {
                $fixed += $totalAssign;
            }
        }

        return $fixed;
    }

    protected function createTimelineEntry(
        int $ticketId,
        string $statusFrom,
        string $statusTo,
        string $notes
    ): void {
        if ($this->dryRun) {
            return;
        }

        TicketTimeline::create([
            'ticket_id' => $ticketId,
            'status_from' => $statusFrom,
            'status_to' => $statusTo,
            'action_by_type' => null, // Legacy fix doesn't have a specific actor
            'action_by_id' => null,
            'notes' => $notes,
            'created_at' => now(),
        ]);

        $this->timelineEntriesCreated++;
    }

    protected function validateFixes(): void
    {
        $issues = [];

        // Check 1: No requested tickets with assigned_engineer_id
        $count1 = DB::table('tickets')
            ->where('status', 'requested')
            ->whereNotNull('assigned_engineer_id')
            ->count();
        if ($count1 > 0) {
            $issues[] = "  ⚠️  {$count1} tickets still have status 'requested' with assigned_engineer_id";
        } else {
            $this->info("  ✓ No requested tickets with assigned_engineer_id");
        }

        // Check 2: No assign tickets with accepted_at
        $count2 = DB::table('tickets')
            ->where('status', 'assign')
            ->whereNotNull('accepted_at')
            ->count();
        if ($count2 > 0) {
            $issues[] = "  ⚠️  {$count2} tickets still have status 'assign' with accepted_at";
        } else {
            $this->info("  ✓ No assign tickets with accepted_at");
        }

        // Check 3: No open visits in completed tickets
        $count3 = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->whereNull('tv.ended_at')
            ->whereIn('t.status', ['complete', 'need_signature'])
            ->count();
        if ($count3 > 0) {
            $issues[] = "  ⚠️  {$count3} visits still open in completed tickets";
        } else {
            $this->info("  ✓ No open visits in completed tickets");
        }

        // Check 4: No multiple open visits
        $count4 = DB::table('tickets as t')
            ->select('t.id')
            ->join('ticket_visits as tv', 't.id', '=', 'tv.ticket_id')
            ->whereNull('tv.ended_at')
            ->groupBy('t.id')
            ->havingRaw('count(tv.id) > 1')
            ->count();
        if ($count4 > 0) {
            $issues[] = "  ⚠️  {$count4} tickets still have multiple open visits";
        } else {
            $this->info("  ✓ No tickets with multiple open visits");
        }

        // Check 5: No assign tickets with open visits
        $count5 = DB::table('tickets as t')
            ->where('t.status', 'assign')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ticket_visits')
                    ->whereColumn('ticket_visits.ticket_id', 't.id')
                    ->whereNull('ticket_visits.ended_at');
            })
            ->count();
        if ($count5 > 0) {
            $issues[] = "  ⚠️  {$count5} tickets still have status 'assign' with open visits";
        } else {
            $this->info("  ✓ No assign tickets with open visits");
        }

        if (!empty($issues)) {
            $this->newLine();
            $this->warn('Validation found remaining issues:');
            foreach ($issues as $issue) {
                $this->warn($issue);
            }
        } else {
            $this->newLine();
            $this->info('✅ All validations passed!');
        }
    }
}

