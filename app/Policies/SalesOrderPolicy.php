<?php

namespace App\Policies;

use App\Enum\AdminTypesEnum;
use App\Models\Delivery;
use App\Models\Employee;
use App\Models\Exhibition;
use App\Models\SalesOrder;
use App\Models\Seller;
use App\Models\Stocker;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Record-level authorization for Sales Orders.
 *
 * Two principal types reach these endpoints: dashboard users authenticate as
 * User, mobile app users authenticate as Employee whose `employable` is the
 * Seller / Exhibition / Stocker / Delivery record referenced by the order.
 */
class SalesOrderPolicy
{
    /**
     * Read access. Dashboard users need the permission plus branch scope;
     * operational roles may only read orders they are linked to.
     */
    public function view(Authenticatable $principal, SalesOrder $order): bool
    {
        if ($principal instanceof User) {
            return $principal->hasPermissionTo('sales-ticket-show')
                && $this->withinBranchScope($principal, $order);
        }

        if ($principal instanceof Employee) {
            return $this->isLinkedEmployee($principal, $order);
        }

        return false;
    }

    /**
     * Act on the order (workflow transitions, serial assignment).
     * Operational roles may only act on orders assigned to them.
     */
    public function update(Authenticatable $principal, SalesOrder $order): bool
    {
        if ($principal instanceof User) {
            return $this->withinBranchScope($principal, $order);
        }

        if ($principal instanceof Employee) {
            return $this->isLinkedEmployee($principal, $order);
        }

        return false;
    }

    public function delete(Authenticatable $principal, SalesOrder $order): bool
    {
        return $principal instanceof User
            && $principal->hasPermissionTo('sales-ticket-delete')
            && $this->withinBranchScope($principal, $order);
    }

    /**
     * A branch admin is confined to their current branch; other dashboard
     * admin types are unrestricted, matching BranchScopeService.
     */
    protected function withinBranchScope(User $user, SalesOrder $order): bool
    {
        if ($user->type !== AdminTypesEnum::BranchADMIN->value || ! $user->current_branch_id) {
            return true;
        }

        return (int) $order->branch_id === (int) $user->current_branch_id;
    }

    /**
     * The employee's underlying operational record must be the one the order
     * points at for its role. Route-model binding alone never grants access.
     */
    protected function isLinkedEmployee(Employee $employee, SalesOrder $order): bool
    {
        $employable = $employee->employable;

        if (! $employable) {
            return false;
        }

        $orderKey = match (true) {
            $employable instanceof Seller => $order->seller_id,
            $employable instanceof Exhibition => $order->exhibition_id,
            $employable instanceof Stocker => $order->stocker_id,
            $employable instanceof Delivery => $order->delivery_id,
            default => null,
        };

        return $orderKey !== null && (int) $orderKey === (int) $employable->getKey();
    }
}
