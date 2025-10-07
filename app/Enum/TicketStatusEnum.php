<?php

namespace App\Enum;

enum TicketStatusEnum: string
{
    case REQUESTED = 'requested';
    case QUEUED = 'queued';
    case ASSIGNED = 'assigned';
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';
    case IN_VISIT = 'in_visit';
    case AWAITING_SPARES = 'awaiting_spares';
    case REVISIT_REQUIRED = 'revisit_required';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
}
