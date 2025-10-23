<?php

namespace App\Jobs;

use App\Enum\TicketStatusEnum;
use App\Models\Ticket;
use App\Services\V1\Auth\Otp\WhatsappSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RemindPendingSignatureJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        // No constructor params needed - this is a scheduled job
    }

    /**
     * Execute the job.
     */
    public function handle(WhatsappSender $whatsapp): void
    {
        try {
            // Get tickets needing signature for more than 24 hours
            $tickets = Ticket::query()
                ->where('status', TicketStatusEnum::NEED_SIGNATURE)
                ->where('report_submitted_at', '<=', now()->subDay())
                ->with(['customer.employee', 'assignedEngineer.employee'])
                ->get();

            foreach ($tickets as $ticket) {
                // Notify customer if they have a phone
                if ($customerPhone = $ticket->customer->employee->phone) {
                    $whatsapp->sendPlain(
                        $customerPhone,
                        "Reminder: Your signature is needed for ticket {$ticket->id}. Please sign the report to complete the service."
                    );
                }

                // Notify engineer if they have WhatsApp enabled
                if ($ticket->assignedEngineer?->whatsapp_notifications && 
                    $engineerPhone = $ticket->assignedEngineer->employee->phone) {
                    $whatsapp->sendPlain(
                        $engineerPhone,
                        "Reminder: Customer signature pending for ticket {$ticket->id} for more than 24 hours."
                    );
                }
            }

            // Get incomplete tickets for more than 3 days
            $tickets = Ticket::query()
                ->where('status', TicketStatusEnum::INCOMPLETE)
                ->where('updated_at', '<=', now()->subDays(3))
                ->with(['customer.employee', 'assignedEngineer.employee'])
                ->get();

            foreach ($tickets as $ticket) {
                // Notify engineer if they have WhatsApp enabled
                if ($ticket->assignedEngineer?->whatsapp_notifications && 
                    $engineerPhone = $ticket->assignedEngineer->employee->phone) {
                    $whatsapp->sendPlain(
                        $engineerPhone,
                        "Reminder: Ticket {$ticket->id} has been incomplete for more than 3 days. Please schedule a revisit or transfer the ticket."
                    );
                }
            }
        } catch (\Exception $e) {
            $this->fail($e);
        }
    }

    /**
     * Get the unique ID for the job.
     */
    public function uniqueId(): string
    {
        return 'remind_pending_signatures_' . now()->format('Y-m-d');
    }

    /**
     * The number of seconds after which the job's unique lock will be released.
     */
    public function uniqueFor(): int
    {
        return 86400; // 24 hours
    }
}
