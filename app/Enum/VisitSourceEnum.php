<?php

namespace App\Enum;

enum VisitSourceEnum: string
{
    case CLIENT_REQUEST = 'client_request';
    case PERIODIC = 'periodic';
    case REVISIT = 'revisit';
}
