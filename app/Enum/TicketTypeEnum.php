<?php

namespace App\Enum;

enum TicketTypeEnum: string
{
    case CLIENT_REQUEST = 'client_request';
    case PERIODIC = 'periodic';
}
