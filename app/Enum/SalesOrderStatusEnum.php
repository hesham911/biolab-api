<?php

namespace App\Enum;

enum SalesOrderStatusEnum: string
{
    case NEW = 'new';
    case TO_EXHIBITION = 'to_exhibition';
    case TO_STORE = 'to_store';
    case TO_DELIVERY = 'to_delivery';
    case OUT_FOR_DELIVERY = 'out_for_delivery';
    case DELIVERED = 'delivered';
    case DELIVERY_FAILED = 'delivery_failed';
    case ON_HOLD = 'on_hold';
    case CANCELLED = 'cancelled';
}
