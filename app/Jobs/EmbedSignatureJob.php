<?php

namespace App\Jobs;

use App\Models\TicketReportSignature;
use App\Services\V1\TicketReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Not currently dispatched from anywhere in the application.
 *
 * It is kept — and routed through TicketReportService — so that re-enabling it
 * cannot reintroduce the report PDF collision. It previously cleared the
 * report_pdf collection and then re-attached under a fixed file name, which
 * destroys the working report before the replacement exists and lets Spatie's
 * basename-matching file remover delete the replacement's own file.
 */
class EmbedSignatureJob
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly TicketReportSignature $signature
    ) {}

    public function handle(TicketReportService $reportService): void
    {
        $visit = $this->signature->ticketVisit;

        if (! $visit) {
            return;
        }

        if (! $reportService->regenerateReportPdf($visit)) {
            $this->fail(new \RuntimeException(
                "Failed to regenerate report PDF for visit {$visit->id}"
            ));
        }
    }
}
