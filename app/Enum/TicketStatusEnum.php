<?php

namespace App\Enum;

enum TicketStatusEnum: string
{
    case REQUESTED = 'requested';
    case ASSIGN = 'assign';
    case REJECT = 'reject';
    case ACCEPT = 'accept';
    case TRANSFER = 'transfer';
    case NEED_SIGNATURE = 'need_signature';
    case COMPLETE = 'complete';
    case INCOMPLETE = 'incomplete';
}
