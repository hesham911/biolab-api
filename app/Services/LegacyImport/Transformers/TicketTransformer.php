<?php

namespace App\Services\LegacyImport\Transformers;

class TicketTransformer
{
    protected array $statusMap;
    protected array $typeMap;
    protected array $priorityMap;

    public function __construct()
    {
        $this->statusMap = config('legacy_import.post_status_map', []);
        $this->typeMap = config('legacy_import.post_type_map', []);
        $this->priorityMap = config('legacy_import.post_priority_map', []);
    }

    public function fromLegacyPost(
        array $post,
        ?int $customerId,
        ?int $productSerialId,
        array $statusHistory
    ): array {
        // Determine current status and timestamps
        $currentStatus = $this->mapStatus($this->getCurrentStatus($statusHistory));
        $timestamps = $this->extractTimestamps($statusHistory);

        return [
            'customer_id' => $customerId,
            'product_serial_id' => $productSerialId,
            'type' => $this->mapType((int)($post['pst_type'] ?? 0)),
            'status' => $currentStatus,
            'priority' => $this->mapPriority((int)($post['pst_important'] ?? 0)),
            'requested_at' => $timestamps['requested_at'] ?? $post['pst_cdate'] ?? now(),
            'queued_at' => $timestamps['queued_at'] ?? null,
            'assigned_at' => $timestamps['assigned_at'] ?? null,
            'accepted_at' => $timestamps['accepted_at'] ?? null,
            'visit_started_at' => $timestamps['visit_started_at'] ?? null,
            'report_submitted_at' => $timestamps['report_submitted_at'] ?? null,
            'completed_at' => $timestamps['completed_at'] ?? null,
            'rejected_at' => $timestamps['rejected_at'] ?? null,
            'transferred_at' => $timestamps['transferred_at'] ?? null,
            'assigned_branch_id' => null, // Will be set from trans_user
            'assigned_engineer_id' => null, // Will be set from trans_user
            'notes' => $post['pst_content'] ?? null,
        ];
    }

    public function extractClientRequestDetails(array $post): ?array
    {
        if ($this->mapType((int)($post['pst_type'] ?? 0)) !== 'client_request') {
            return null;
        }

        return [
            'alarm_code' => $post['pst_title'] ?? null,
            'alarm_message' => $post['pst_content'] ?? null,
            'order_type' => $this->mapPriority((int)($post['pst_important'] ?? 0)),
        ];
    }

    protected function getCurrentStatus(array $statusHistory): int
    {
        if (empty($statusHistory)) {
            return 1; // Default: requested
        }

        // Get the latest status
        $latest = end($statusHistory);
        return (int)($latest['order_status'] ?? 1);
    }

    protected function extractTimestamps(array $statusHistory): array
    {
        $timestamps = [
            'requested_at' => null,
            'queued_at' => null,
            'assigned_at' => null,
            'accepted_at' => null,
            'visit_started_at' => null,
            'report_submitted_at' => null,
            'completed_at' => null,
            'rejected_at' => null,
            'transferred_at' => null,
        ];

        foreach ($statusHistory as $entry) {
            $status = (int)($entry['order_status'] ?? 0);
            $date = $entry['date_status'] ?? null;

            if (!$date) {
                continue;
            }

            // Map status to timestamp field
            switch ($status) {
                case 1: // requested
                    if (!$timestamps['requested_at']) {
                        $timestamps['requested_at'] = $date;
                    }
                    break;
                case 2: // assign
                    if (!$timestamps['assigned_at']) {
                        $timestamps['assigned_at'] = $date;
                    }
                    break;
                case 3: // accept/processing
                    if (!$timestamps['accepted_at']) {
                        $timestamps['accepted_at'] = $date;
                    }
                    if (!$timestamps['visit_started_at']) {
                        $timestamps['visit_started_at'] = $date;
                    }
                    break;
                case 4: // need_signature
                    if (!$timestamps['report_submitted_at']) {
                        $timestamps['report_submitted_at'] = $date;
                    }
                    break;
                case 5: // complete
                    if (!$timestamps['completed_at']) {
                        $timestamps['completed_at'] = $date;
                    }
                    break;
            }
        }

        return $timestamps;
    }

    protected function mapStatus(int $legacyStatus): string
    {
        return $this->statusMap[$legacyStatus] ?? 'requested';
    }

    protected function mapType(int $legacyType): string
    {
        return $this->typeMap[$legacyType] ?? 'client_request';
    }

    protected function mapPriority(int $legacyPriority): string
    {
        return $this->priorityMap[$legacyPriority] ?? 'normal';
    }

    public function buildTimeline(array $statusHistory, array $userMap): array
    {
        $timeline = [];

        $previousStatus = null;
        foreach ($statusHistory as $entry) {
            $statusTo = $this->mapStatus((int)($entry['order_status'] ?? 1));
            
            if ($previousStatus && $previousStatus !== $statusTo) {
                $timeline[] = [
                    'status_from' => $previousStatus,
                    'status_to' => $statusTo,
                    'action_by_type' => null, // Will be determined from context
                    'action_by_id' => null,
                    'notes' => null,
                    'created_at' => $entry['date_status'] ?? now(),
                ];
            }

            $previousStatus = $statusTo;
        }

        return $timeline;
    }

    public function buildVisitsFromTransfers(array $transfers, array $engineerMap): array
    {
        $visits = [];
        $visitNo = 1;

        foreach ($transfers as $transfer) {
            $legacyUsrId = (int)($transfer['usr_id'] ?? 0);
            $engineerId = $engineerMap[$legacyUsrId] ?? null;

            if (!$engineerId) {
                continue; // Skip if engineer not found
            }

            $visits[] = [
                'visit_no' => $visitNo++,
                'engineer_id' => $engineerId,
                'source' => 'client_request', // Default
                'scheduled_for' => $transfer['cdate'] ?? null,
                'started_at' => $transfer['cdate'] ?? null,
                'ended_at' => null,
                'is_final' => false,
            ];
        }

        // Mark the last visit as final if exists
        if (!empty($visits)) {
            $visits[count($visits) - 1]['is_final'] = true;
        }

        return $visits;
    }
}

