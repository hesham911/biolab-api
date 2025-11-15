<?php

namespace App\Jobs;

use App\Models\TicketReportSignature;
use App\Services\V1\PdfReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EmbedSignatureJob
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private readonly TicketReportSignature $signature
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(PdfReportService $pdfService): void
    {
        try {
            $visit = $this->signature->ticketVisit;
            $ticket = $visit->ticket;

            // Delete old PDF if exists
            $visit->clearMediaCollection('report_pdf');

            // Generate new PDF with embedded signature
            $pdfPath = $pdfService->generateTicketReport($ticket, $visit);

            // Store PDF in media collection
            $visit->addMedia($pdfPath)
                ->usingName("Ticket {$ticket->id} Visit {$visit->visit_no} Report")
                ->usingFileName("ticket_{$ticket->id}_visit_{$visit->visit_no}.pdf")
                ->toMediaCollection('report_pdf');
        } catch (\Exception $e) {
            $this->fail($e);
        }
    }
}
