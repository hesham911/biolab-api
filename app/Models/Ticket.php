<?php

namespace App\Models;

use App\Enum\TicketPriorityEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Ticket extends Model implements HasMedia
{
    use InteractsWithMedia, SoftDeletes;

    protected $fillable = [
        'customer_id',
        'product_serial_id',
        'type',
        'status',
        'priority',
        'requested_at',
        'queued_at',
        'assigned_at',
        'accepted_at',
        'visit_started_at',
        'report_submitted_at',
        'completed_at',
        'rejected_at',
        'transferred_at',
        'archived_at',
        'assigned_branch_id',
        'assigned_engineer_id',
        'reject_reason',
        'notes',
    ];

    protected $casts = [
        'type' => TicketTypeEnum::class,
        'status' => TicketStatusEnum::class,
        'priority' => TicketPriorityEnum::class,
        'requested_at' => 'datetime',
        'queued_at' => 'datetime',
        'assigned_at' => 'datetime',
        'accepted_at' => 'datetime',
        'visit_started_at' => 'datetime',
        'report_submitted_at' => 'datetime',
        'completed_at' => 'datetime',
        'rejected_at' => 'datetime',
        'transferred_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/gif', 'application/pdf']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(300)
            ->height(300)
            ->sharpen(10);
    }

    // Relationships
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function productSerial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class);
    }

    public function assignedBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'assigned_branch_id');
    }

    public function assignedEngineer(): BelongsTo
    {
        return $this->belongsTo(Engineer::class, 'assigned_engineer_id');
    }

    public function clientRequestDetails(): HasOne
    {
        return $this->hasOne(TicketClientRequestDetails::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(TicketVisit::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(TicketTransfer::class);
    }

    public function equipmentHistory(): HasOne
    {
        return $this->hasOne(EquipmentHistoryCache::class, 'product_serial_id', 'product_serial_id');
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(TicketTimeline::class)->orderBy('created_at');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(TicketAction::class)->orderBy('created_at');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(TicketConversation::class)->orderBy('created_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at');
    }

    public function reportSignatures(): HasManyThrough
    {
        return $this->hasManyThrough(TicketReportSignature::class, TicketVisit::class, 'ticket_id', 'ticket_visit_id');
    }

    public function pendingTransfers(): HasMany
    {
        return $this->hasMany(PendingTransfer::class);
    }

    // Scopes
    public function scopeForBranch($query, $branchId)
    {
        return $query->where('assigned_branch_id', $branchId);
    }

    public function scopeForEngineer($query, $engineerId)
    {
        return $query->where('assigned_engineer_id', $engineerId);
    }

    public function scopeForCustomer($query, $customerId)
    {
        return $query->where('customer_id', $customerId);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeByType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeByPriority($query, $priority)
    {
        return $query->where('priority', $priority);
    }

    public function scopeArchived($query, $archived = true)
    {
        return $archived
            ? $query->whereNotNull('archived_at')
            : $query->whereNull('archived_at');
    }

    /**
     * Scope: tickets considered "open".
     * Open = any status except COMPLETE, and not archived.
     */
    public function scopeOpen($query)
    {
        return $query->where('status', '!=', TicketStatusEnum::COMPLETE)
            ->whereNull('archived_at');
    }

    // Helper methods
    public function isClientRequest(): bool
    {
        return $this->type === TicketTypeEnum::CLIENT_REQUEST;
    }

    public function isPeriodic(): bool
    {
        return $this->type === TicketTypeEnum::PERIODIC;
    }

    public function canBeAssigned(): bool
    {
        return $this->status === TicketStatusEnum::REQUESTED;
    }

    public function canBeAccepted(): bool
    {
        return $this->status === TicketStatusEnum::ASSIGN;
    }

    public function canBeRejected(): bool
    {
        return $this->status === TicketStatusEnum::ASSIGN;
    }

    public function canBeTransferred(): bool
    {
        return in_array($this->status, [
            TicketStatusEnum::ACCEPT,
            TicketStatusEnum::INCOMPLETE,
        ]);
    }

    public function needsSignature(): bool
    {
        return $this->status === TicketStatusEnum::NEED_SIGNATURE;
    }

    public function isComplete(): bool
    {
        return $this->status === TicketStatusEnum::COMPLETE;
    }

    public function isIncomplete(): bool
    {
        return $this->status === TicketStatusEnum::INCOMPLETE;
    }

    /**
     * Helper: whether the ticket is considered open.
     */
    public function isOpen(): bool
    {
        return $this->status !== TicketStatusEnum::COMPLETE && $this->archived_at === null;
    }

    public function getCurrentVisit(): ?TicketVisit
    {
        return $this->visits()->where('is_final', false)->latest()->first();
    }

    public function getFinalVisit(): ?TicketVisit
    {
        return $this->visits()->where('is_final', true)->latest()->first();
    }

    public function getOpenVisit(): ?TicketVisit
    {
        return $this->visits()->whereNull('ended_at')->first();
    }

    public function hasOpenVisit(): bool
    {
        return $this->getOpenVisit() !== null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Scope to filter tickets based on various criteria.
     */
    public function scopeFilter($query, array $filters)
    {
        $query->distinct();

        return $query->when($filters['status'] ?? null, function ($query, $status) {
            $query->where('status', $status);
        })
            ->when($filters['type'] ?? null, function ($query, $type) {
                $query->where('type', $type);
            })
            ->when($filters['priority'] ?? null, function ($query, $priority) {
                $query->where('priority', $priority);
            })
            ->when($filters['ticket_id'] ?? null, function ($query, $ticketId) {
                $query->where('id', $ticketId);
            })
            ->when($filters['branch_id'] ?? null, function ($query, $branchId) {
                $query->where('assigned_branch_id', $branchId);
            })
            ->when($filters['engineer_id'] ?? null, function ($query, $engineerId) {
                $query->where('assigned_engineer_id', $engineerId);
            })
            ->when($filters['customer_id'] ?? null, function ($query, $customerId) {
                $query->where('customer_id', $customerId);
            })
            ->when($filters['product_id'] ?? null, function ($query, $productId) {
                $query->whereHas('productSerial', function ($q) use ($productId) {
                    $q->where('product_id', $productId);
                });
            })
            ->when($filters['date_from'] ?? null, function ($query, $date) {
                $query->whereBusinessDateFrom('created_at', $date);
            })
            ->when($filters['date_to'] ?? null, function ($query, $date) {
                $query->whereBusinessDateTo('created_at', $date);
            })
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('customer.employee', function ($customerQuery) use ($search) {
                        $customerQuery->where('name', 'like', "%{$search}%");
                    })
                        ->orWhereHas('productSerial.product', function ($productQuery) use ($search) {
                            $productQuery->where('name_en', 'like', "%{$search}%")
                                ->orWhere('name_ar', 'like', "%{$search}%")
                                ->orWhere('model', 'like', "%{$search}%");
                        })
                        ->orWhereHas('productSerial', function ($serialQuery) use ($search) {
                            $serialQuery->where('serial_number', 'like', "%{$search}%");
                        });
                });
            })
            ->when($filters['received_by_option_id'] ?? null, function ($query, $receivedByOptionId) {
                $ids = is_array($receivedByOptionId) ? $receivedByOptionId : [$receivedByOptionId];
                $query->whereHas('visits.reportForm', function ($visitQuery) use ($ids) {
                    $visitQuery->where(function ($q) use ($ids) {
                        foreach ($ids as $id) {
                            $q->orWhereJsonContains('received_by', $id);
                        }
                    });
                });
            })
            ->when($filters['sort_by'] ?? null, function ($query, $sortBy) {
                $direction = in_array($sortBy, ['oldest', 'asc']) ? 'asc' : 'desc';
                $query->orderBy('id', $direction);
            }, function ($query) {
                // Default sorting: newest first (highest ID)
                $query->orderBy('id', 'desc');
            });
    }
}
