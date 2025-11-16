<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendWhatsAppOnEngineerSignatureJob
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private readonly Ticket $ticket
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(WhatsappSender $whatsapp): void
    {
        // Get customer phone safely (customer/employee may be missing)
        $customerPhone = optional(optional($this->ticket->customer)->employee)->phone;

        // If there's no phone, just skip sending WhatsApp instead of failing the job
        if (!$customerPhone) {
            // You can log here if needed, but don't mark the job as failed
            // \Log::warning('Ticket engineer signature WhatsApp skipped because customer has no phone', [
            //     'ticket_id' => $this->ticket->id,
            // ]);

            return;
        }

        // Send WhatsApp message
        try {
            $whatsapp->sendPlain(
                $customerPhone,
                "Signature added to report of ticket {$this->ticket->id}. If you didn't do that please contact Biolab Manager."
            );
        } catch (\Exception $e) {
            $this->fail($e);
        }
    }
}
