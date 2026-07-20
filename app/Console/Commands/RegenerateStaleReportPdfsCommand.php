<?php

namespace App\Console\Commands;

use App\Models\TicketVisit;
use App\Services\V1\TicketReportService;
use Illuminate\Console\Command;

class RegenerateStaleReportPdfsCommand extends Command
{
    protected $signature = 'reports:regenerate-stale {--visit= : Only consider this single visit id}';

    protected $description = 'Regenerate report PDFs that are stale (missing or older than the latest signature).';

    /**
     * Administrator-invoked, idempotent recovery for post-commit regeneration
     * failures. Reads current committed data, regenerates only stale reports,
     * and is safe to run repeatedly (each visit ends with exactly one current
     * PDF via the per-visit advisory lock).
     */
    public function handle(TicketReportService $reportService): int
    {
        $stale = 0;
        $regenerated = 0;
        $failed = 0;

        TicketVisit::query()
            ->whereHas('signatures')
            ->when($this->option('visit'), fn ($query, $visitId) => $query->whereKey($visitId))
            ->each(function (TicketVisit $visit) use ($reportService, &$stale, &$regenerated, &$failed): void {
                if (! $visit->reportPdfIsStale()) {
                    return;
                }

                $stale++;

                if ($reportService->ensureReportPdfCurrent($visit)) {
                    $regenerated++;
                } else {
                    $failed++;
                    $this->warn("Visit {$visit->id}: regeneration failed, previous PDF kept.");
                }
            });

        $this->info("Stale visits: {$stale}, regenerated: {$regenerated}, still failing: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
