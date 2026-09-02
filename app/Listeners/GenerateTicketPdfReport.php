<?php

namespace App\Listeners;

use App\Events\TicketCompleted;
use App\Services\V1\TicketReportService;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Not registered in EventServiceProvider and event discovery is disabled, so
 * this listener is currently unreachable.
 *
 * It is kept — and routed through TicketReportService — so that registering it
 * cannot reintroduce the report PDF collision. It previously attached a report
 * under a fixed file name derived from the visit id, which collides with the
 * shared flat reports/ directory used by every report PDF.
 */
class GenerateTicketPdfReport
{
    use InteractsWithQueue;

    public function __construct(
        private TicketReportService $reportService
    ) {}

    public function handle(TicketCompleted $event): void
    {
        $this->reportService->regenerateReportPdf($event->visit);
    }
}
