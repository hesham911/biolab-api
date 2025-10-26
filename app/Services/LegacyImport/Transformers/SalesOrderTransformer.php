<?php

namespace App\Services\LegacyImport\Transformers;

class SalesOrderTransformer
{
    public function fromLegacyOrder(
        array $order,
        ?int $customerId,
        ?int $sellerId,
        ?int $exhibitionId,
        ?int $stockerId,
        ?int $deliveryId,
        ?int $branchId
    ): array {
        // Determine final status from workflow states
        $status = $this->determineStatus($order);
        
        // Extract timestamps
        $timestamps = $this->extractTimestamps($order);
        
        // Determine priority
        $priority = $this->determinePriority($order);
        
        return [
            'code' => $order['no_order'],
            'source' => 'dashboard', // Assuming all are from dashboard
            'customer_id' => $customerId,
            'branch_id' => $branchId,
            'seller_id' => $sellerId,
            'exhibition_id' => $exhibitionId,
            'stocker_id' => $stockerId,
            'delivery_id' => $deliveryId,
            'status' => $status,
            'priority' => $priority,
            'notes' => $order['order_details'] ?? null,
            'hold_reason' => $this->getHoldReason($order),
            'cancel_reason' => null,
            'requested_at' => $timestamps['requested_at'],
            'exhibition_assigned_at' => $timestamps['exhibition_assigned_at'],
            'store_assigned_at' => $timestamps['store_assigned_at'],
            'delivery_assigned_at' => $timestamps['delivery_assigned_at'],
            'out_for_delivery_at' => $timestamps['out_for_delivery_at'],
            'delivered_at' => $timestamps['delivered_at'],
            'created_by_id' => null, // Will be set if we can determine
            'updated_by_id' => null,
        ];
    }

    protected function determineStatus(array $order): string
    {
        $spState = (int)($order['order_state_saleperson'] ?? 0);
        $exState = (int)($order['order_state_exhibitionperson'] ?? 0);
        $stState = (int)($order['order_state_stockkeeper'] ?? 0);
        $dlState = (int)($order['order_state_delivery'] ?? 0);
        $clState = (int)($order['order_state_client'] ?? 0);

        // Check from end of workflow backwards
        if ($clState == 4) {
            return 'delivered';
        }

        if ($dlState == 4 || $dlState == 3) {
            return 'out_for_delivery';
        }

        if ($stState == 2) {
            return 'to_delivery';
        }

        if ($exState == 2) {
            return 'to_store';
        }

        if ($spState == 2) {
            return 'to_exhibition';
        }

        if ($spState == 1 || $exState == 1 || $stState == 1 || $dlState == 1) {
            return 'on_hold';
        }

        return 'new';
    }

    protected function extractTimestamps(array $order): array
    {
        return [
            'requested_at' => $this->parseDateTime($order['datetime_insert'] ?? null),
            'exhibition_assigned_at' => $this->parseDateTime($order['datetime_saleperson'] ?? null),
            'store_assigned_at' => $this->parseDateTime($order['datetime_exhibitionperson'] ?? null),
            'delivery_assigned_at' => $this->parseDateTime($order['datetime_stockkeeper'] ?? null),
            'out_for_delivery_at' => $this->parseDateTime($order['datetime_out'] ?? null),
            'delivered_at' => $this->parseDateTime($order['datetime_arrival'] ?? $order['datetime_delivery'] ?? null),
        ];
    }

    protected function parseDateTime(?string $datetime): ?string
    {
        if (!$datetime || $datetime == '0000-00-00 00:00:00') {
            return null;
        }
        return $datetime;
    }

    protected function determinePriority(array $order): string
    {
        $typeOrder = (int)($order['type_order'] ?? 0);
        return $typeOrder == 1 ? 'urgent' : 'normal';
    }

    protected function getHoldReason(array $order): ?string
    {
        $reasons = array_filter([
            $order['pending_reason_saleperson'] ?? null,
            $order['pending_reason_exhibitionperson'] ?? null,
            $order['pending_reason_stockkeeper'] ?? null,
            $order['pending_reason_delivery'] ?? null,
        ]);

        return !empty($reasons) ? implode('; ', $reasons) : null;
    }

    public function buildEvents(array $order, array $userMaps): array
    {
        $events = [];
        $currentStatus = 'new';

        // Event 1: Salesperson action
        if ($order['datetime_saleperson'] ?? null) {
            $spState = (int)($order['order_state_saleperson'] ?? 0);
            $toStatus = $spState == 2 ? 'to_exhibition' : ($spState == 1 ? 'on_hold' : 'new');
            
            $events[] = [
                'from_status' => $currentStatus,
                'to_status' => $toStatus,
                'actor_type' => 'seller',
                'actor_id' => $this->resolveUserId($order['userid_saleperson'] ?? 0, 'seller', $userMaps),
                'note' => $order['pending_reason_saleperson'] ?? null,
                'occurred_at' => $this->parseDateTime($order['datetime_saleperson']),
            ];
            $currentStatus = $toStatus;
        }

        // Event 2: Exhibition action
        if ($order['datetime_exhibitionperson'] ?? null) {
            $exState = (int)($order['order_state_exhibitionperson'] ?? 0);
            $toStatus = $exState == 2 ? 'to_store' : ($exState == 1 ? 'on_hold' : $currentStatus);
            
            if ($toStatus !== $currentStatus) {
                $events[] = [
                    'from_status' => $currentStatus,
                    'to_status' => $toStatus,
                    'actor_type' => 'exhibition',
                    'actor_id' => $this->resolveUserId($order['userid_exhibitionperson'] ?? 0, 'exhibition', $userMaps),
                    'note' => $order['pending_reason_exhibitionperson'] ?? null,
                    'occurred_at' => $this->parseDateTime($order['datetime_exhibitionperson']),
                ];
                $currentStatus = $toStatus;
            }
        }

        // Event 3: Stocker action
        if ($order['datetime_stockkeeper'] ?? null) {
            $stState = (int)($order['order_state_stockkeeper'] ?? 0);
            $toStatus = $stState == 2 ? 'to_delivery' : ($stState == 1 ? 'on_hold' : $currentStatus);
            
            if ($toStatus !== $currentStatus) {
                $events[] = [
                    'from_status' => $currentStatus,
                    'to_status' => $toStatus,
                    'actor_type' => 'stocker',
                    'actor_id' => $this->resolveUserId($order['userid_stockkeeper'] ?? 0, 'stocker', $userMaps),
                    'note' => $order['pending_reason_stockkeeper'] ?? null,
                    'occurred_at' => $this->parseDateTime($order['datetime_stockkeeper']),
                ];
                $currentStatus = $toStatus;
            }
        }

        // Event 4: Delivery out
        $datetimeOut = $this->parseDateTime($order['datetime_out'] ?? null);
        if ($datetimeOut) {
            $toStatus = 'out_for_delivery';
            
            if ($toStatus !== $currentStatus) {
                $events[] = [
                    'from_status' => $currentStatus,
                    'to_status' => $toStatus,
                    'actor_type' => 'delivery',
                    'actor_id' => $this->resolveUserId($order['userid_delivery'] ?? $order['userid_captain'] ?? 0, 'delivery', $userMaps),
                    'note' => null,
                    'occurred_at' => $datetimeOut,
                ];
                $currentStatus = $toStatus;
            }
        }

        // Event 5: Delivered
        $deliveredAt = $this->parseDateTime($order['datetime_arrival'] ?? $order['datetime_delivery'] ?? null);
        if ($deliveredAt) {
            $toStatus = 'delivered';
            
            if ($toStatus !== $currentStatus) {
                $events[] = [
                    'from_status' => $currentStatus,
                    'to_status' => $toStatus,
                    'actor_type' => 'delivery',
                    'actor_id' => $this->resolveUserId($order['userid_delivery'] ?? 0, 'delivery', $userMaps),
                    'note' => null,
                    'occurred_at' => $deliveredAt,
                ];
            }
        }

        return $events;
    }

    protected function resolveUserId(int $legacyUserId, string $type, array $userMaps): ?int
    {
        if ($legacyUserId == 0) {
            return null;
        }

        return $userMaps[$type][$legacyUserId] ?? null;
    }
}

