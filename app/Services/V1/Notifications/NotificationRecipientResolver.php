<?php

namespace App\Services\V1\Notifications;

use App\Models\SalesOrder;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class NotificationRecipientResolver
{
    /**
     * Get dashboard users who should receive notification for a ticket
     *
     * @param Ticket $ticket
     * @return Collection<User>
     */
    public function getTicketRecipients(Ticket $ticket): Collection
    {
        // Get relevant branch IDs
        $branchIds = collect([
            $ticket->assigned_branch_id,
            $ticket->customer?->branches->pluck('id')->toArray(),
        ])->flatten()->filter()->unique()->values();

        return $this->getUsersWithPermission('ticket-show', $branchIds);
    }

    /**
     * Get dashboard users who should receive notification for a sales order
     *
     * @param SalesOrder $salesOrder
     * @return Collection<User>
     */
    public function getSalesOrderRecipients(SalesOrder $salesOrder): Collection
    {
        $branchIds = collect([$salesOrder->branch_id])->filter();

        return $this->getUsersWithPermission('sales-ticket-show', $branchIds);
    }

    /**
     * Get users with specific permission, filtered by branches
     *
     * @param string $permission
     * @param Collection $branchIds
     * @return Collection<User>
     */
    protected function getUsersWithPermission(string $permission, Collection $branchIds): Collection
    {
        // Get all active users with the permission
        $users = User::query()
            ->where('is_active', true)
            ->permission($permission)
            ->get()
            // في بعض الحالات نفس اليوزر بيرجع أكتر من مرة لو عنده أكتر من رول/برميشن
            // علشان كده بنضمن إن كل يوزر يبقى مرة واحدة بس
            ->unique('id')
            ->values();

        return $users->filter(function (User $user) use ($branchIds) {
            // Check if user is super admin (has access to all branches)
            if ($this->isSuperAdmin($user)) {
                return true;
            }

            // If no branches specified, don't send to regular users
            if ($branchIds->isEmpty()) {
                return false;
            }

            // Check if user has access to any of the branches
            $userBranchIds = $user->branches()->pluck('branches.id');
            return $branchIds->intersect($userBranchIds)->isNotEmpty();
        });
    }

    /**
     * Check if user is super admin
     */
    protected function isSuperAdmin(User $user): bool
    {
        // Check if user has super admin role or all permissions
        return $user->hasRole('super-admin') 
            || $user->hasRole('admin') 
            || $user->can('*');
    }
}
