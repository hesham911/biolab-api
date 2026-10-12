<?php

namespace App\Services\V1\Delete;

use App\Models\Employee;

/**
 * Removes the login record that backs a role model (Engineer, Seller, Stocker,
 * Delivery, Exhibition).
 *
 * The role services used to hand this record to {@see UserDeletionService},
 * which both raised a TypeError - `Employee` and `User` are siblings, not
 * subclasses - and asked the wrong question: every table that service inspects
 * (`sales_orders.created_by_id`, `ticket_actions.created_by`,
 * `branchables.assigned_by`, ...) is keyed on `users.id`, so an `employees.id`
 * compared against it is meaningless.
 *
 * `otps.employee_id` is the only foreign key pointing at `employees`, and it is
 * ON DELETE SET NULL, so a soft delete here strands nothing. Access is revoked
 * with the record so a deleted employee cannot keep using an issued token.
 */
class EmployeeDeletionService
{
    /**
     * @return list<string>
     */
    public function getDeletionErrors(Employee $employee): array
    {
        return [];
    }

    public function canDelete(Employee $employee): bool
    {
        return $this->getDeletionErrors($employee) === [];
    }

    public function delete(Employee $employee): bool
    {
        $employee->tokens()->delete();

        return (bool) $employee->delete();
    }
}
