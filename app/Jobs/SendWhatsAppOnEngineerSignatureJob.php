<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendWhatsAppOnEngineerSignatureJob implements ShouldQueue, ShouldBeUnique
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
        // Get customer phone
        $customerPhone = $this->ticket->customer->employee->phone;
        if (!$customerPhone) {
            $this->fail(new \RuntimeException('Customer has no phone number'));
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

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return "whatsapp_signature_{$this->ticket->id}";
    }

    /**
     * The number of seconds after which the job's unique lock will be released.
     */
    public function uniqueFor(): int
    {
        return 300; // 5 minutes
    }
}
