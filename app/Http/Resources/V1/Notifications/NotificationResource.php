<?php

namespace App\Http\Resources\V1\Notifications;

use App\Models\SalesOrder;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = $this->data['type'] ?? null;
        $entity = $this->data['entity'] ?? null;
        $entityId = $this->data['entity_id'] ?? null;

        // Get branch information from notification data first
        $branchId = $this->data['branch_id'] ?? null;
        $branchName = $this->data['branch_name'] ?? null;

        // If branch info is missing, try to get it from the entity
        if (($branchId === null || $branchName === null) && $entityId) {
            if ($type === 'ticket' && $entity === 'ticket') {
                // Use cache to avoid N+1 queries
                $cacheKey = "ticket_branch_{$entityId}";
                $branchInfo = Cache::remember($cacheKey, 3600, function () use ($entityId) {
                    $ticket = Ticket::with('assignedBranch')->find($entityId);
                    if ($ticket && $ticket->assignedBranch) {
                        return [
                            'branch_id' => $ticket->assigned_branch_id,
                            'branch_name' => $ticket->assignedBranch->name,
                        ];
                    }

                    return null;
                });

                if ($branchInfo) {
                    if ($branchId === null) {
                        $branchId = $branchInfo['branch_id'];
                    }
                    if ($branchName === null) {
                        $branchName = $branchInfo['branch_name'];
                    }
                }
            } elseif ($type === 'sales' && $entity === 'sales_order') {
                // Use cache to avoid N+1 queries
                $cacheKey = "sales_order_branch_{$entityId}";
                $branchInfo = Cache::remember($cacheKey, 3600, function () use ($entityId) {
                    $salesOrder = SalesOrder::with('branch')->find($entityId);
                    if ($salesOrder && $salesOrder->branch) {
                        return [
                            'branch_id' => $salesOrder->branch_id,
                            'branch_name' => $salesOrder->branch->name,
                        ];
                    }

                    return null;
                });

                if ($branchInfo) {
                    if ($branchId === null) {
                        $branchId = $branchInfo['branch_id'];
                    }
                    if ($branchName === null) {
                        $branchName = $branchInfo['branch_name'];
                    }
                }
            }
        }

        return [
            'id' => $this->id,
            // Useful for debugging which user owns this notification
            'notifiable_id' => $this->notifiable_id,
            'notifiable_type' => $this->notifiable_type,
            'type' => $type,
            'entity' => $entity,
            'entity_id' => $entityId,
            'title' => $this->data['title'] ?? '',
            'body' => $this->data['body'] ?? '',
            'route' => $this->data['route'] ?? null,
            'event_type' => $this->data['event_type'] ?? null,
            'branch_id' => $branchId,
            'branch_name' => $branchName,
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
