<?php

namespace App\Services\LegacyImport\Transformers;

use App\Enum\TicketStatusEnum;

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

    /**
     * Build a single visit from post data (for posts with pst_repair or single post visits)
     */
    public function buildVisitFromPost(
        array $post,
        array $transfers,
        array $engineerMap,
        ?array $achievementReport = null,
        ?string $completionTimestamp = null,
        ?int $visitNo = null
    ): ?array {
        // Determine engineer from transfers or post
        $engineerId = null;
        
        if (!empty($transfers)) {
            // Use first transfer's engineer
            $firstTransfer = $transfers[0];
            $legacyUsrId = (int)($firstTransfer['usr_id'] ?? 0);
            $engineerId = $engineerMap[$legacyUsrId] ?? null;
        }
        
        // Fallback to pst_usr if no transfers
        if (!$engineerId && isset($post['pst_usr'])) {
            $legacyUsrId = (int)$post['pst_usr'];
            $engineerId = $engineerMap[$legacyUsrId] ?? null;
        }

        if (!$engineerId) {
            return null; // Can't create visit without engineer
        }

        // Determine visit number
        $visitNumber = $visitNo ?? 1;

        // Determine dates
        $postDate = $post['pst_cdate'] ?? now();
        $startedAt = !empty($transfers) ? ($transfers[0]['cdate'] ?? $postDate) : $postDate;
        $endedAt = null;
        $isFinal = false;

        // If has achievement_report, close the visit
        if ($achievementReport !== null) {
            $endedAt = $completionTimestamp ?? $startedAt;
            $isFinal = true;
        }

        return [
            'visit_no' => $visitNumber,
            'engineer_id' => $engineerId,
            'source' => $this->mapType((int)($post['pst_type'] ?? 0)) === 'periodic' ? 'periodic' : 'client_request',
            'scheduled_for' => $startedAt,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'is_final' => $isFinal,
        ];
    }

    public function buildVisitsFromTransfers(
        array $transfers,
        array $engineerMap,
        ?array $achievementReport = null,
        array $documents = [],
        ?string $completionTimestamp = null
    ): array {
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

        // Mark the last visit as final if exists and has report
        // Report forms should be created if achievement_report exists (signatures may be added later)
        if (!empty($visits)) {
            $hasReport = $achievementReport !== null;
            
            if ($hasReport) {
                // Close the last visit if it has report (signatures are optional in legacy system)
                // Use completion timestamp if available, otherwise use started_at
                $lastVisit = &$visits[count($visits) - 1];
                $lastVisit['ended_at'] = $completionTimestamp ?? $lastVisit['started_at'];
                $lastVisit['is_final'] = true;
            }
        }

        return $visits;
    }

    /**
     * Determine correct ticket status based on actual ticket data from database
     */
    public function determineCorrectStatusFromActualData($ticket): string
    {
        // 1. بدون مهندس → requested
        if (!$ticket->assigned_engineer_id) {
            return TicketStatusEnum::REQUESTED->value;
        }

        // 2. مع مهندس - نفحص الزيارات
        $visits = $ticket->visits;
        
        if ($visits->isEmpty()) {
            // مرتبط بمهندس لكن بدون زيارة → assign
            return TicketStatusEnum::ASSIGN->value;
        }

        // 3. فحص حالة الزيارات
        $hasOpenVisit = $visits->contains(fn($v) => $v->ended_at === null);
        $allVisitsEnded = $visits->every(fn($v) => $v->ended_at !== null);

        // 4. إذا فيه زيارة مفتوحة → accept (المهندس قبل وبدأ الزيارة)
        if ($hasOpenVisit) {
            return TicketStatusEnum::ACCEPT->value;
        }

        // 5. كل الزيارات منتهية - نفحص التقارير
        if ($allVisitsEnded) {
            $lastVisit = $visits->sortByDesc('visit_no')->first();
            $report = $lastVisit?->reportForm;

            // 5a. بدون report → assign (يحتاج قبول وإضافة report)
            if (!$report) {
                return TicketStatusEnum::ASSIGN->value;
            }

            // 5b. مع report - نفحص job_completed و signatures
            $hasSignatures = $lastVisit->signatures->isNotEmpty();
            
            // 5b-i. بدون توقيعات → need_signature
            if (!$hasSignatures) {
                return TicketStatusEnum::NEED_SIGNATURE->value;
            }

            // 5b-ii. مع توقيعات - نفحص job_completed
            if ($report->job_completed) {
                // مكتمل → complete
                return TicketStatusEnum::COMPLETE->value;
            } else {
                // غير مكتمل → incomplete
                return TicketStatusEnum::INCOMPLETE->value;
            }
        }

        // 6. Default: assign (مرتبط بمهندس لكن بدون زيارة مكتملة)
        return TicketStatusEnum::ASSIGN->value;
    }
}

