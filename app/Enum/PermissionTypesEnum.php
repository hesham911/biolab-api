<?php

namespace App\Enum;

enum PermissionTypesEnum: string
{
    case ADMIN    = 'admin';
    case BRANCH   = 'branch';
    case ALL      = 'all';
}
