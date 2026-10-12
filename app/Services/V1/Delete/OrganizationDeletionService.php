<?php

namespace App\Services\V1\Delete;

use App\Models\Organization;
use App\Models\SalesOrder;
use App\Models\Ticket;

class OrganizationDeletionService
{
    public function canDelete(Organization $organization): array
    {
        $errors = [];

        // Equipment is checked before the customers, and regardless of whether
        // the organization has any: `product_serials.organization_id` survives
        // a soft delete untouched, so deleting the organization would leave
        // live equipment attached to a record the dashboard no longer lists.
        if ($organization->productSerials()->exists()) {
            $errors[] = 'المنظمة مرتبطة بمعدات';
        }

        // Get all customer IDs for this organization
        $customerIds = $organization->customers()->pluck('id');

        if ($customerIds->isEmpty()) {
            return $errors;
        }

        // Check if any customers have tickets
        $hasTickets = Ticket::whereIn('customer_id', $customerIds)->exists();

        if ($hasTickets) {
            $errors[] = 'المنظمة لديها عملاء لديهم طلبات صيانة';
        }

        // Check if any customers have sales orders
        $hasSalesOrders = SalesOrder::whereIn('customer_id', $customerIds)->exists();

        if ($hasSalesOrders) {
            $errors[] = 'المنظمة لديها عملاء لديهم طلبات مبيعات';
        }

        return $errors;
    }

    public function delete(Organization $organization): bool
    {
        $errors = $this->canDelete($organization);
        if (! empty($errors)) {
            throw new \Exception(implode(' ', $errors));
        }

        // Soft delete all related customers
        $organization->customers()->each(function ($customer) {
            $customer->delete();
        });

        // Soft delete all related branches
        $organization->branches()->each(function ($branch) {
            $branch->delete();
        });

        // Soft delete the organization
        return $organization->delete();
    }
}
