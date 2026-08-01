<?php

namespace App\Http\Resources\V1\SalesTickets;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $creator = $this->resolveCreator();
        $currentAssignee = $this->resolveCurrentAssignee();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'source' => $this->source,
            'source_label' => trans('sales_orders.source.'.$this->source),
            'type' => $this->type,
            'type_label' => $this->type ? trans('sales_orders.type.'.$this->type) : null,
            'status' => $this->status->value,
            'status_label' => trans('sales_orders.status.'.$this->status->value),
            'current_stage' => $this->status->value,
            'current_stage_label' => trans('sales_orders.status.'.$this->status->value),
            'creator' => $creator ? new SalesParticipantResource($creator) : null,
            'current_assignee' => $currentAssignee ? new SalesParticipantResource($currentAssignee) : null,
            'participants' => SalesParticipantResource::collection($this->resolveParticipants()),
            'priority' => $this->priority,
            'notes' => $this->notes,
            'timestamps' => [
                'requested_at' => optional($this->requested_at)?->toDateTimeString(),
                'exhibition_assigned_at' => optional($this->exhibition_assigned_at)?->toDateTimeString(),
                'store_assigned_at' => optional($this->store_assigned_at)?->toDateTimeString(),
                'delivery_assigned_at' => optional($this->delivery_assigned_at)?->toDateTimeString(),
                'out_for_delivery_at' => optional($this->out_for_delivery_at)?->toDateTimeString(),
                'delivered_at' => optional($this->delivered_at)?->toDateTimeString(),
            ],
            'customer' => $this->whenLoaded('customer', function () {
                return [
                    'id' => $this->customer->id,
                    'name' => $this->customer->employee->name ?? null,
                ];
            }),
            'branch' => $this->whenLoaded('branch', function () {
                $locale = app()->getLocale();
                $name = $locale === 'ar'
                    ? ($this->branch->name_ar ?: $this->branch->name_en)
                    : ($this->branch->name_en ?: $this->branch->name_ar);

                return [
                    'id' => $this->branch->id,
                    'name' => $name,
                ];
            }),
            'seller' => $this->whenLoaded('seller', fn () => ['id' => $this->seller->id, 'name' => $this->seller->employee->name ?? null]),
            'exhibition' => $this->whenLoaded('exhibition', fn () => ['id' => $this->exhibition->id, 'name' => $this->exhibition->employee->name ?? null]),
            'stocker' => $this->whenLoaded('stocker', fn () => ['id' => $this->stocker->id, 'name' => $this->stocker->employee->name ?? null]),
            'delivery' => $this->whenLoaded('delivery', fn () => ['id' => $this->delivery->id, 'name' => $this->delivery->employee->name ?? null]),
            // The default must be a closure: passing `$this->items` directly
            // evaluates it immediately and lazy-loads items on every row.
            'items' => $this->whenLoaded('items', fn () => SalesOrderItemResource::collection($this->items)),
            'events' => $this->whenLoaded('events', function () {
                return $this->events->map(function ($e) {
                    return [
                        'from' => $e->from_status,
                        'to' => $e->to_status,
                        'actor_type' => $e->actor_type,
                        'actor_id' => $e->actor_id,
                        'note' => $e->note,
                        'occurred_at' => optional($e->occurred_at)?->toDateTimeString(),
                    ];
                });
            }),
            /**
             * Normalized status timeline. Only detail responses load `events`.
             *
             * `from` / `to` are intentionally null: sales_order_events records
             * no assignee snapshot, so historical ownership cannot be proven
             * from stored data. Current foreign keys are NOT substituted here.
             * `recorded_actor` is echoed verbatim without a resolved name -
             * on several workflow paths it holds the receiving entity rather
             * than the acting user. Both are addressed by the history phase.
             */
            'timeline' => $this->whenLoaded('events', function () {
                return $this->events
                    ->sortBy('occurred_at')
                    ->values()
                    ->map(function ($e) {
                        return [
                            'id' => $e->id,
                            'stage' => $e->to_status,
                            'from_status' => $e->from_status,
                            'to_status' => $e->to_status,
                            'from' => null,
                            'to' => null,
                            'recorded_actor' => $e->actor_type ? [
                                'type' => $e->actor_type,
                                'id' => $e->actor_id,
                            ] : null,
                            'notes' => $e->note,
                            'created_at' => optional($e->occurred_at)?->toIso8601String(),
                            'assignee_data_recorded' => false,
                        ];
                    });
            }),
        ];
    }
}
