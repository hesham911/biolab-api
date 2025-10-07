<?php

namespace App\Listeners;

use App\Events\TicketCompleted;
use App\Services\V1\PdfReportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class GenerateTicketPdfReport implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private PdfReportService $pdfService
    ) {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(TicketCompleted $event): void
    {
        $ticket = $event->ticket;
        $visit = $event->visit;

        // Generate PDF report
        $pdfPath = $this->pdfService->generateTicketReport($ticket, $visit);

        // Store PDF in media collection
        $visit->addMedia($pdfPath)
            ->usingName("Ticket {$ticket->id} Report")
            ->usingFileName("ticket_{$ticket->id}_visit_{$visit->id}.pdf")
            ->toMediaCollection('report_pdf');
    }
}