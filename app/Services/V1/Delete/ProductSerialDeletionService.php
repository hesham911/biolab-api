<?php

namespace App\Services\V1\Delete;

use App\Models\EquipmentHistoryCache;
use App\Models\ProductSerial;
use App\Models\SalesOrderItem;
use App\Models\Ticket;

/**
 * Decides whether a piece of equipment may be removed from the dashboard.
 *
 * Deletion through the dashboard stays a soft delete. The guard therefore has
 * to stand in for the database, because none of the foreign keys pointing at
 * `product_serials` ever fire on a soft delete:
 *
 * - `tickets.product_serial_id`            ON DELETE SET NULL
 * - `sales_order_items.product_serial_id`  ON DELETE SET NULL
 * - `equipment_history_cache.product_serial_id` ON DELETE CASCADE
 *
 * Two of those silently detach a unit from the maintenance or sales record it
 * belongs to, and the third destroys its MTTR/MTBF history, so any such
 * reference is a permanent block rather than something to clear.
 *
 * Dependencies are checked with trashed rows included: `Ticket` is itself
 * soft-deleting, so a plain relation call hides exactly the history that must
 * block deletion.
 */
class ProductSerialDeletionService
{
    /**
     * Statuses meaning the unit is in the field or in transit.
     *
     * @var list<string>
     */
    private const IN_SERVICE_STATUSES = ['working', 'delivered', 'shipped'];

    public function canDelete(ProductSerial $productSerial): bool
    {
        return $this->getDeletionErrors($productSerial) === [];
    }

    /**
     * Assignment errors come first: they describe the unit's current state and
     * are the ones an operator can act on. Historical references follow and
     * cannot be cleared at all.
     *
     * @return list<string>
     */
    public function getDeletionErrors(ProductSerial $productSerial): array
    {
        return array_merge(
            $this->getAssignmentErrors($productSerial),
            $this->getHistoricalErrors($productSerial),
        );
    }

    /**
     * Current-state blockers: the unit is still assigned or still in service.
     *
     * @return list<string>
     */
    public function getAssignmentErrors(ProductSerial $productSerial): array
    {
        $errors = [];

        if ($productSerial->organization_id !== null) {
            $errors[] = 'المعدة مرتبطة بعميل';
        }

        if ($productSerial->branch_id !== null) {
            $errors[] = 'المعدة مرتبطة بفرع';
        }

        if (in_array((string) $productSerial->status, self::IN_SERVICE_STATUSES, true)) {
            $errors[] = 'المعدة في الخدمة أو في الطريق ولا يمكن حذفها';
        }

        return $errors;
    }

    /**
     * Permanent blockers: deleting would detach or destroy history.
     *
     * @return list<string>
     */
    public function getHistoricalErrors(ProductSerial $productSerial): array
    {
        $errors = [];

        if (Ticket::withTrashed()->where('product_serial_id', $productSerial->id)->exists()) {
            $errors[] = 'المعدة مرتبطة بطلبات صيانة';
        }

        if (SalesOrderItem::where('product_serial_id', $productSerial->id)->exists()) {
            $errors[] = 'المعدة مرتبطة بطلبات مبيعات';
        }

        if (EquipmentHistoryCache::where('product_serial_id', $productSerial->id)->exists()) {
            $errors[] = 'المعدة لديها سجل صيانة';
        }

        if ($productSerial->legacy_customer_id !== null) {
            $errors[] = 'المعدة مرتبطة بسجل عميل سابق';
        }

        return $errors;
    }

    /**
     * True when the unit carries history that no amount of unassignment can
     * clear. Callers use this to tell an operator "not now" apart from "never".
     */
    public function hasHistoricalDependencies(ProductSerial $productSerial): bool
    {
        return $this->getHistoricalErrors($productSerial) !== [];
    }
}
