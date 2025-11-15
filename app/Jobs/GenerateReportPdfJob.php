<?php

namespace App\Jobs;

use App\Models\TicketVisit;
use App\Services\V1\PdfReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateReportPdfJob
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private readonly TicketVisit $visit
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(PdfReportService $pdfService): void
    {
        try {
            // Delete old PDF if exists
            $this->visit->clearMediaCollection('report_pdf');

            // Generate new PDF with signatures
            $pdfPath = $pdfService->generateTicketReport($this->visit->ticket, $this->visit);

            // Store PDF in media collection
            $this->visit->addMedia($pdfPath)
                ->usingName("Ticket {$this->visit->ticket->id} Visit {$this->visit->visit_no} Report")
                ->usingFileName("ticket_{$this->visit->ticket->id}_visit_{$this->visit->visit_no}.pdf")
                ->toMediaCollection('report_pdf');
        } catch (\Exception $e) {
            $this->fail($e);
        }
    }
}
