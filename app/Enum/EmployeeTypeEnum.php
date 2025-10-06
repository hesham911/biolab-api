<?php

namespace App\Enum;

enum EmployeeTypeEnum: string
{
    case CUSTOMER           = 'customer';
    case ENGINEER           = 'engineer';
    case SELLER            = 'seller';
    case STOCKER           = 'stocker';
    case DELIVERY          = 'delivery';
    case EXHIBITION        = 'exhibition';
}
