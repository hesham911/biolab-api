<?php

namespace App\Console\Commands;

use App\Enum\TicketStatusEnum;
use App\Models\Ticket;
use App\Models\TicketTimeline;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LegacyFixTicketStatus extends Command
{
    protected $signature = 'legacy:fix:ticket-status 
                            {--dry-run : Preview changes without applying them}
                            {--batch-size=100 : Number of tickets to process per batch}
                            {--ticket-id= : Fix specific ticket by ID}';

    protected $description = 'Fix ticket status based on visits, reports, and engineer assignment';

    protected int $fixedCount = 0;
    protected int $skippedCount = 0;
    protected array $statusChanges = [];

    public function handle(): int
    {
        $this->info('🔍 Analyzing and fixing ticket statuses...');
        $this->newLine();

        if ($this->option('dry-run')) {
            $this->warn('⚠️  DRY RUN MODE - No changes will be made');
            $this->newLine();
        }

        // Get tickets to fix
        $ticketId = $this->option('ticket-id');
        $query = Ticket::with(['visits', 'visits.reportForm', 'visits.signatures']);

        if ($ticketId) {
            $query->where('id', $ticketId);
            $this->info("Processing ticket #{$ticketId}");
        } else {
            $this->info('Processing all migrated tickets...');
        }

        $totalTickets = $query->count();
        $this->info("Total tickets to analyze: {$totalTickets}");
        $this->newLine();

        $batchSize = (int)$this->option('batch-size');
        $progressBar = $this->output->createProgressBar($totalTickets);
        $progressBar->start();

        $query->orderBy('id')->chunk($batchSize, function ($tickets) use ($progressBar) {
            foreach ($tickets as $ticket) {
                $this->processTicket($ticket);
                $progressBar->advance();
            }
        });

        $progressBar->finish();
        $this->newLine(2);

        // Display results
        $this->displayResults();

        if ($this->option('dry-run')) {
            $this->warn('⚠️  This was a DRY RUN - No changes were made');
            $this->info('Run without --dry-run to apply changes');
        } else {
            $this->info("✅ Fixed {$this->fixedCount} tickets");
        }

        return Command::SUCCESS;
    }

    protected function processTicket(Ticket $ticket): void
    {
        $currentStatus = $ticket->status->value;
        $correctStatus = $this->getCorrectStatus($ticket);

        if ($currentStatus === $correctStatus) {
            $this->skippedCount++;
            return;
        }

        // Store change for reporting
        $this->statusChanges[] = [
            'ticket_id' => $ticket->id,
            'from' => $currentStatus,
            'to' => $correctStatus,
            'engineer_id' => $ticket->assigned_engineer_id,
            'visits_count' => $ticket->visits->count(),
        ];

        if (!$this->option('dry-run')) {
            $this->fixTicketStatus($ticket, $correctStatus, $currentStatus);
        }

        $this->fixedCount++;
    }

    protected function getCorrectStatus(Ticket $ticket): string
    {
        // 1. بدون مهندس → requested
        if (!$ticket->assigned_engineer_id) {
            return TicketStatusEnum::REQUESTED->value;
        }

        // 2. مع مهندس - نفحص الزيارات
        $visits = $ticket->visits;
        
        if ($visits->isEmpty()) {
            // مرتبط بمهندس لكن بدون زيارة → assign
            return TicketStatusEnum::ASSIGN->value;
        }

        // 3. فحص حالة الزيارات
        $hasOpenVisit = $visits->contains(fn($v) => $v->ended_at === null);
        $allVisitsEnded = $visits->every(fn($v) => $v->ended_at !== null);

        // 4. إذا فيه زيارة مفتوحة → accept (المهندس قبل وبدأ الزيارة)
        if ($hasOpenVisit) {
            return TicketStatusEnum::ACCEPT->value;
        }

        // 5. كل الزيارات منتهية - نفحص التقارير
        if ($allVisitsEnded) {
            $lastVisit = $visits->sortByDesc('visit_no')->first();
            $report = $lastVisit?->reportForm;

            // 5a. بدون report → assign (يحتاج قبول وإضافة report)
            if (!$report) {
                return TicketStatusEnum::ASSIGN->value;
            }

            // 5b. مع report - نفحص job_completed و signatures
            $hasSignatures = $lastVisit->signatures->isNotEmpty();
            
            // 5b-i. بدون توقيعات → need_signature
            if (!$hasSignatures) {
                return TicketStatusEnum::NEED_SIGNATURE->value;
            }

            // 5b-ii. مع توقيعات - نفحص job_completed
            if ($report->job_completed) {
                // مكتمل → complete
                return TicketStatusEnum::COMPLETE->value;
            } else {
                // غير مكتمل → incomplete
                return TicketStatusEnum::INCOMPLETE->value;
            }
        }

        // 6. Default: assign (مرتبط بمهندس لكن بدون زيارة مكتملة)
        return TicketStatusEnum::ASSIGN->value;
    }

    protected function fixTicketStatus(Ticket $ticket, string $newStatus, string $oldStatus): void
    {
        DB::transaction(function () use ($ticket, &$newStatus, $oldStatus) {
            // Re-check current status to avoid conflicts
            $currentTicket = Ticket::find($ticket->id);
            if (!$currentTicket || $currentTicket->status->value !== $oldStatus) {
                return; // Status changed, skip
            }

            // Update ticket status
            $currentTicket->status = TicketStatusEnum::from($newStatus);
            $currentTicket->save();

            // Create timeline entry
            TicketTimeline::create([
                'ticket_id' => $currentTicket->id,
                'status_from' => $oldStatus,
                'status_to' => $newStatus,
                'action_by_type' => null,
                'action_by_id' => null,
                'notes' => 'Legacy data fix - Status corrected based on visits and reports',
                'created_at' => now(),
            ]);
        });
    }

    protected function displayResults(): void
    {
        $this->info('=== Results ===');
        $this->newLine();

        // Group changes by status transition
        $changesByTransition = [];
        foreach ($this->statusChanges as $change) {
            $key = "{$change['from']} → {$change['to']}";
            if (!isset($changesByTransition[$key])) {
                $changesByTransition[$key] = 0;
            }
            $changesByTransition[$key]++;
        }

        $this->table(
            ['From Status', 'To Status', 'Count'],
            collect($changesByTransition)->map(function ($count, $transition) {
                [$from, $to] = explode(' → ', $transition);
                return [$from, $to, $count];
            })->values()->toArray()
        );

        $this->newLine();
        $this->info("Total changes: {$this->fixedCount}");
        $this->info("Skipped (already correct): {$this->skippedCount}");

        // Show sample changes
        if (!empty($this->statusChanges) && $this->option('dry-run')) {
            $this->newLine();
            $this->info('Sample changes (first 10):');
            $this->table(
                ['Ticket ID', 'From', 'To', 'Engineer ID', 'Visits'],
                collect($this->statusChanges)->take(10)->map(function ($change) {
                    return [
                        $change['ticket_id'],
                        $change['from'],
                        $change['to'],
                        $change['engineer_id'] ?? 'null',
                        $change['visits_count'],
                    ];
                })->toArray()
            );
        }
    }
}
