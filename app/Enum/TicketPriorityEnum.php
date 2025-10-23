<?php

namespace App\Enum;

enum TicketPriorityEnum: string
{
    case URGENT = 'urgent';
    case HIGH = 'high';
    case MEDIUM = 'medium';
    case LOW = 'low';

    case NORMAL = 'normal';
}
