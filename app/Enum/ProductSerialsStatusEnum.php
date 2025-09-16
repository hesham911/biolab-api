<?php

namespace App\Enum;

enum ProductSerialsStatusEnum: string
{
    case AVAILABLE      = 'available';
    case RESERVED       = 'reserved';
    case ALLOCATED      = 'allocated';
    case SHIPPED        = 'shipped';
    case DELIVERED      = 'delivered';
    case WORKING        = 'working';
    case MAINTENANCE    = 'maintenance';
    case SCRAPPED       = 'scrapped';
}
