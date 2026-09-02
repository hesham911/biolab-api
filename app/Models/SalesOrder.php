<?php

namespace App\Models;

use App\Enum\DeliveryFailureReasonEnum;
use App\Enum\SalesOrderStatusEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesOrder extends Model
{
    use SoftDeletes;

    /**
     * Relations required to render the normalized participant payload.
     * Kept in one place so controllers and the workflow service cannot drift.
     *
     * @var list<string>
     */
    public const PARTICIPANT_RELATIONS = [
        'creator',
        'seller.employee',
        'exhibition.employee',
        'stocker.employee',
        'delivery.employee',
        'customer.employee',
        'branch',
        'latestEvent',
    ];

    /**
     * `created_by_id` is deliberately not mass-assignable: it identifies the
     * authenticated dashboard creator and must never come from request input.
     */
    protected $fillable = [
        'code',
        'source',
        'type',
        'customer_id',
        'branch_id',
        'seller_id',
        'exhibition_id',
        'stocker_id',
        'delivery_id',
        'status',
        'priority',
        'notes',
        'hold_reason',
        'cancel_reason',
        'requested_at',
        'exhibition_assigned_at',
        'store_assigned_at',
        'delivery_assigned_at',
        'out_for_delivery_at',
        'delivered_at',
        'delivery_failure_reason',
        'delivery_failed_at',
        'updated_by_id',
    ];

    protected $casts = [
        'status' => SalesOrderStatusEnum::class,
        'requested_at' => 'datetime',
        'exhibition_assigned_at' => 'datetime',
        'store_assigned_at' => 'datetime',
        'delivery_assigned_at' => 'datetime',
        'out_for_delivery_at' => 'datetime',
        'delivered_at' => 'datetime',
        'delivery_failed_at' => 'datetime',
        'delivery_failure_reason' => DeliveryFailureReasonEnum::class,
    ];

    // Relations
    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SalesOrderEvent::class);
    }

    /**
     * Single most recent workflow event. Eager-loaded on list endpoints so the
     * `on_hold` assignee can be resolved without loading the full timeline.
     */
    public function latestEvent(): HasOne
    {
        return $this->hasOne(SalesOrderEvent::class, 'sales_order_id')->latestOfMany('occurred_at');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class);
    }

    public function stocker(): BelongsTo
    {
        return $this->belongsTo(Stocker::class);
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /**
     * Centralized eager loading for every endpoint returning a Sales Order.
     * Prevents the participant-name N+1 (each employable resolves its name
     * through the related Employee record).
     */
    public function scopeWithParticipants(Builder $query): Builder
    {
        return $query->with(self::PARTICIPANT_RELATIONS);
    }

    /**
     * Load the participant relations onto an already-retrieved model.
     * Use after a workflow transition so the response is never stale.
     */
    public function loadParticipants(bool $withTimeline = false): static
    {
        $relations = self::PARTICIPANT_RELATIONS;

        if ($withTimeline) {
            $relations[] = 'events';
        }

        return $this->load($relations);
    }

    /**
     * The original creator, resolved strictly from `source`.
     *
     * Dashboard orders are authored by a User (`created_by_id`); seller orders
     * are authored by a Seller (`seller_id`). Legacy dashboard rows carry no
     * creator and return null - they never fall back to the seller.
     *
     * @return array{model: Model, type: string, role: string, stage: ?string, participated_at: mixed}|null
     */
    public function resolveCreator(): ?array
    {
        $creator = match ($this->source) {
            'dashboard' => $this->created_by_id ? $this->creator : null,
            'seller' => $this->seller_id ? $this->seller : null,
            default => null,
        };

        if (! $creator) {
            return null;
        }

        return [
            'model' => $creator,
            'type' => $this->source === 'dashboard' ? 'dashboard_user' : 'seller',
            'role' => 'creator',
            'stage' => SalesOrderStatusEnum::NEW->value,
            'participated_at' => $this->requested_at ?? $this->created_at,
        ];
    }

    /**
     * The participant currently responsible for the order.
     *
     * Terminal and hold states are handled explicitly: `delivered` hands over
     * to the customer as final receiver, `cancelled`/`new` have no assignee,
     * and `on_hold` is only resolved when the last recorded event proves who
     * held it. Nothing is ever inferred from unrelated fields.
     *
     * @return array{model: Model, type: string, role: string, stage: ?string, participated_at: mixed}|null
     */
    public function resolveCurrentAssignee(): ?array
    {
        $stage = $this->status?->value;

        return match ($this->status) {
            SalesOrderStatusEnum::TO_EXHIBITION => $this->buildAssignee($this->exhibition_id, $this->exhibition, 'exhibition', 'current_assignee', $stage, $this->exhibition_assigned_at),
            SalesOrderStatusEnum::TO_STORE => $this->buildAssignee($this->stocker_id, $this->stocker, 'stocker', 'current_assignee', $stage, $this->store_assigned_at),
            SalesOrderStatusEnum::TO_DELIVERY => $this->buildAssignee($this->delivery_id, $this->delivery, 'delivery', 'current_assignee', $stage, $this->delivery_assigned_at),
            SalesOrderStatusEnum::OUT_FOR_DELIVERY => $this->buildAssignee($this->delivery_id, $this->delivery, 'delivery', 'current_assignee', $stage, $this->out_for_delivery_at),
            SalesOrderStatusEnum::DELIVERED => $this->buildAssignee($this->customer_id, $this->customer, 'customer', 'final_receiver', $stage, $this->delivered_at),
            // A failed attempt does not hand the order back: the goods are
            // still physically with the delivery employee until reassignment.
            SalesOrderStatusEnum::DELIVERY_FAILED => $this->buildAssignee($this->delivery_id, $this->delivery, 'delivery', 'current_assignee', $stage, $this->delivery_failed_at),
            SalesOrderStatusEnum::ON_HOLD => $this->resolveHoldAssignee(),
            default => null,
        };
    }

    /**
     * Resolve who held the order when it was placed on hold.
     *
     * Only the last recorded event is trusted, and only when its actor still
     * matches the corresponding foreign key on this row - otherwise the
     * assignment was replaced and the historical holder is unprovable.
     * Returns null rather than guessing.
     *
     * @return array{model: Model, type: string, role: string, stage: ?string, participated_at: mixed}|null
     */
    protected function resolveHoldAssignee(): ?array
    {
        $event = $this->latestEvent;

        if (! $event || ! $event->actor_id) {
            return null;
        }

        [$foreignKey, $participant] = match ($event->actor_type) {
            'exhibition' => [$this->exhibition_id, $this->exhibition],
            'stocker' => [$this->stocker_id, $this->stocker],
            'delivery' => [$this->delivery_id, $this->delivery],
            'seller' => [$this->seller_id, $this->seller],
            default => [null, null],
        };

        if (! $participant || (int) $foreignKey !== (int) $event->actor_id) {
            return null;
        }

        return [
            'model' => $participant,
            'type' => $event->actor_type,
            'role' => 'current_assignee',
            'stage' => SalesOrderStatusEnum::ON_HOLD->value,
            'participated_at' => $event->occurred_at,
        ];
    }

    /**
     * Every participant currently linked to the order, in workflow order.
     * Deduplicated by type + id; this is the unique participant list, not the
     * chronological participation timeline.
     *
     * @return list<array{model: Model, type: string, role: string, stage: ?string, participated_at: mixed}>
     */
    public function resolveParticipants(): array
    {
        $participants = [];
        $seen = [];

        $push = function (?array $descriptor) use (&$participants, &$seen): void {
            if (! $descriptor) {
                return;
            }

            $key = $descriptor['type'].':'.$descriptor['model']->getKey();

            if (isset($seen[$key])) {
                return;
            }

            $seen[$key] = true;
            $participants[] = $descriptor;
        };

        $push($this->resolveCreator());
        $push($this->buildAssignee($this->seller_id, $this->seller, 'seller', 'participant', SalesOrderStatusEnum::NEW->value, $this->requested_at ?? $this->created_at));
        $push($this->buildAssignee($this->exhibition_id, $this->exhibition, 'exhibition', 'receiver', SalesOrderStatusEnum::TO_EXHIBITION->value, $this->exhibition_assigned_at));
        $push($this->buildAssignee($this->stocker_id, $this->stocker, 'stocker', 'receiver', SalesOrderStatusEnum::TO_STORE->value, $this->store_assigned_at));
        $push($this->buildAssignee($this->delivery_id, $this->delivery, 'delivery', 'receiver', SalesOrderStatusEnum::TO_DELIVERY->value, $this->delivery_assigned_at));
        $push($this->buildAssignee($this->customer_id, $this->customer, 'customer', 'final_receiver', SalesOrderStatusEnum::DELIVERED->value, $this->delivered_at));

        return $participants;
    }

    /**
     * Build a participant descriptor, but only when both the foreign key and
     * the related record actually exist.
     *
     * @return array{model: Model, type: string, role: string, stage: ?string, participated_at: mixed}|null
     */
    protected function buildAssignee(?int $foreignKey, ?Model $participant, string $type, string $role, ?string $stage, mixed $participatedAt): ?array
    {
        if (! $foreignKey || ! $participant) {
            return null;
        }

        return [
            'model' => $participant,
            'type' => $type,
            'role' => $role,
            'stage' => $stage,
            'participated_at' => $participatedAt,
        ];
    }

    public function scopeFilter($query, array $filters)
    {
        return $query
            ->when($filters['status'] ?? null, function ($query, $status) {
                $query->where('status', $status);
            })
            ->when($filters['type'] ?? null, function ($query, $type) {
                $query->where('type', $type);
            })
            ->when($filters['date_from'] ?? null, function ($query, $date) {
                $query->whereBusinessDateFrom('created_at', $date);
            })
            ->when($filters['priority'] ?? null, function ($query, $priority) {
                $query->where('priority', $priority);
            })
            ->when($filters['source'] ?? null, function ($query, $source) {
                $query->where('source', $source);
            })
            ->when($filters['date_to'] ?? null, function ($query, $date) {
                $query->whereBusinessDateTo('created_at', $date);
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('notes', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('hold_reason', 'like', "%{$search}%")
                        ->orWhere('cancel_reason', 'like', "%{$search}%");
                });
            });
    }
}
