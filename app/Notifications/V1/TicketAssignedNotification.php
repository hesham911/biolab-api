<?php

namespace App\Notifications\V1;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Ticket $ticket
    ) {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $customerName = $this->ticket->customer->employee->user->name ?? 'Unknown';
        $equipmentName = $this->ticket->productSerial->product->name ?? 'Unknown';
        
        return (new MailMessage)
            ->subject('New Maintenance Ticket Assigned')
            ->line("A new maintenance ticket (#{$this->ticket->id}) has been assigned to you.")
            ->line("Customer: {$customerName}")
            ->line("Equipment: {$equipmentName}")
            ->line("Priority: " . ucfirst($this->ticket->priority->value))
            ->action('View Ticket', url("/tickets/{$this->ticket->id}"))
            ->line('Please review and accept or reject the ticket as soon as possible.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $customerName = $this->ticket->customer->employee->user->name ?? 'Unknown';
        $equipmentName = $this->ticket->productSerial->product->name ?? 'Unknown';
        
        return [
            'ticket_id' => $this->ticket->id,
            'type' => 'ticket_assigned',
            'message' => "New maintenance ticket #{$this->ticket->id} has been assigned to you",
            'customer_name' => $customerName,
            'equipment_name' => $equipmentName,
            'priority' => $this->ticket->priority->value,
        ];
    }
}
