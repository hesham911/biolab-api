<?php

namespace App\Observers;

use App\Models\Customer;
use Illuminate\Support\Facades\Log;

class CustomerObserver
{
    /**
     * Handle the Customer "created" event.
     */
    public function created(Customer $customer): void
    {
        // Auto-link customer to organization's branches if not already linked
        if ($customer->organization_id && $customer->branches()->count() === 0) {
            // Owner customers get all branches (active and inactive)
            // Employee customers only get active branches
            $query = $customer->organization->branches();

            if ($customer->type !== 'owner') {
                $query->where('is_active', true);
            }

            $organizationBranches = $query->pluck('id')->toArray();

            if (! empty($organizationBranches)) {
                try {
                    $attachData = collect($organizationBranches)->mapWithKeys(fn ($id) => [
                        $id => [
                            'assigned_by' => auth()->id(),
                            'assigned_at' => now(),
                        ],
                    ])->all();
                    $customer->branches()->attach($attachData);
                    Log::info('Auto-linked customer to organization branches', [
                        'customer_id' => $customer->id,
                        'customer_type' => $customer->type,
                        'organization_id' => $customer->organization_id,
                        'branch_ids' => $organizationBranches,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Failed to auto-link customer to branches', [
                        'customer_id' => $customer->id,
                        'organization_id' => $customer->organization_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Handle the Customer "updated" event.
     */
    public function updated(Customer $customer): void
    {
        //
    }

    /**
     * Handle the Customer "deleted" event.
     */
    public function deleted(Customer $customer): void
    {
        //
    }

    /**
     * Handle the Customer "restored" event.
     */
    public function restored(Customer $customer): void
    {
        //
    }

    /**
     * Handle the Customer "force deleted" event.
     */
    public function forceDeleted(Customer $customer): void
    {
        //
    }
}
