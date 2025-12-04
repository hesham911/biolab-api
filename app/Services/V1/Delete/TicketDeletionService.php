<?php

namespace App\Services\V1\Delete;

use App\Models\Ticket;
use App\Models\TicketVisit;

class TicketDeletionService
{
    public function canDelete(Ticket $ticket): bool
    {
        // Check if ticket has maintenance report (TicketVisit with TicketReportForm)
        $hasReport = $ticket->visits()
            ->whereHas('reportForm')
            ->exists();

        if ($hasReport) {
            return false;
        }

        // Check if ticket has been transferred to an engineer
        if ($ticket->assigned_engineer_id !== null) {
            return false;
        }

        return true;
    }

    public function getDeletionErrors(Ticket $ticket): array
    {
        $errors = [];

        $hasReport = $ticket->visits()
            ->whereHas('reportForm')
            ->exists();

        if ($hasReport) {
            $errors[] = 'الطلب له تقرير صيانة';
        }

        if ($ticket->assigned_engineer_id !== null) {
            $errors[] = 'الطلب تم تحويله إلى مهندس';
        }

        return $errors;
    }
}
