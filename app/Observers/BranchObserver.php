<?php

namespace App\Observers;

use App\Models\Branch;
use App\Models\Customer;
use Illuminate\Support\Facades\Log;

class BranchObserver
{
    /**
     * Handle the Branch "created" event.
     */
    public function created(Branch $branch): void
    {
        // Auto-link branch to organization's owner customers
        if ($branch->organization_id) {
            $ownerCustomers = Customer::where('organization_id', $branch->organization_id)
                ->where('type', 'owner')
                ->where('is_active', true)
                ->pluck('id')
                ->toArray();

            if (! empty($ownerCustomers)) {
                try {
                    // Use syncWithoutDetaching to avoid removing existing links
                    $attachData = collect($ownerCustomers)->mapWithKeys(fn ($id) => [
                        $id => [
                            'assigned_by' => auth()->id(),
                            'assigned_at' => now(),
                        ],
                    ])->all();
                    $branch->customers()->syncWithoutDetaching($attachData);
                    Log::info('Auto-linked branch to organization owner customers', [
                        'branch_id' => $branch->id,
                        'organization_id' => $branch->organization_id,
                        'customer_ids' => $ownerCustomers,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Failed to auto-link branch to owner customers', [
                        'branch_id' => $branch->id,
                        'organization_id' => $branch->organization_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Handle the Branch "updated" event.
     */
    public function updated(Branch $branch): void
    {
        //
    }

    /**
     * Handle the Branch "deleted" event.
     */
    public function deleted(Branch $branch): void
    {
        //
    }

    /**
     * Handle the Branch "restored" event.
     */
    public function restored(Branch $branch): void
    {
        //
    }

    /**
     * Handle the Branch "force deleted" event.
     */
    public function forceDeleted(Branch $branch): void
    {
        //
    }
}
