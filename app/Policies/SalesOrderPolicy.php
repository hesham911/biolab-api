<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\SalesOrder;

class SalesOrderPolicy
{
    public function view(Employee $employee, SalesOrder $order): bool
    {
        return true; // refined later per roles/branches
    }

    public function update(Employee $employee, SalesOrder $order): bool
    {
        return true;
    }
}


