<?php

namespace App\Services\V1\Delete;

use App\Models\ReceivedByOption;
use App\Models\TicketReportForm;

class ReceivedByOptionDeletionService
{
    public function canDelete(ReceivedByOption $receivedByOption): bool
    {
        // Check if this option is used in any maintenance report
        // TicketReportForm.received_by is a JSON array containing option IDs
        $isUsed = TicketReportForm::whereJsonContains('received_by', $receivedByOption->id)
            ->exists();

        return ! $isUsed;
    }

    public function getDeletionErrors(ReceivedByOption $receivedByOption): array
    {
        $errors = [];

        $isUsed = TicketReportForm::whereJsonContains('received_by', $receivedByOption->id)
            ->exists();

        if ($isUsed) {
            $errors[] = 'معالجة الصيانة مرتبطة بتقرير صيانة';
        }

        return $errors;
    }
}
