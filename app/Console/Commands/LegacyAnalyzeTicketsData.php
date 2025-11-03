<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Carbon\Carbon;
use App\Models\Ticket;

class LegacyAnalyzeTicketsData extends Command
{
    protected $signature = 'legacy:analyze:tickets
                {--last-month : تحليل بيانات آخر شهر فقط}
                {--output= : مسار ملف الإخراج}';
    
    protected $description = 'تحليل شامل للبيانات المنقولة وتحديد المشاكل';

    public function handle(): int
    {
        $this->info('🔍 بدء تحليل البيانات المنقولة...');
        $this->newLine();

        $lastMonth = $this->option('last-month');
        $outputPath = $this->option('output') ?? storage_path('app/public/legacy_analysis_report.json');

        // تحديد تاريخ آخر شهر
        $dateFilter = $lastMonth ? Carbon::now()->subMonth() : null;

        $analysis = [
            'timestamp' => now()->toDateTimeString(),
            'date_filter' => $dateFilter?->toDateString(),
            'summary' => [],
            'issues' => [],
            'details' => []
        ];

        // 1. تحليل إجمالي التذاكر
        $this->info('=== 1. إحصائيات عامة ===');
        $summary = $this->analyzeSummary($dateFilter);
        $analysis['summary'] = $summary;
        $this->displaySummary($summary);

        // 2. تحليل المشاكل الحرجة
        $this->newLine();
        $this->info('=== 2. المشاكل الحرجة ===');
        $criticalIssues = $this->analyzeCriticalIssues($dateFilter);
        $analysis['issues']['critical'] = $criticalIssues;
        $this->displayCriticalIssues($criticalIssues);

        // 3. تحليل Status
        $this->newLine();
        $this->info('=== 3. تحليل Status ===');
        $statusIssues = $this->analyzeStatusIssues($dateFilter);
        $analysis['issues']['status'] = $statusIssues;
        $this->displayStatusIssues($statusIssues);

        // 4. تحليل Visits
        $this->newLine();
        $this->info('=== 4. تحليل Visits ===');
        $visitIssues = $this->analyzeVisitIssues($dateFilter);
        $analysis['issues']['visits'] = $visitIssues;
        $this->displayVisitIssues($visitIssues);

        // 5. تحليل Timestamps
        $this->newLine();
        $this->info('=== 5. تحليل Timestamps ===');
        $timestampIssues = $this->analyzeTimestampIssues($dateFilter);
        $analysis['issues']['timestamps'] = $timestampIssues;
        $this->displayTimestampIssues($timestampIssues);

        // 6. تحليل Compatibility مع النظام الجديد
        $this->newLine();
        $this->info('=== 6. تحليل التوافق مع النظام الجديد ===');
        $compatibilityIssues = $this->analyzeCompatibility($dateFilter);
        $analysis['issues']['compatibility'] = $compatibilityIssues;
        $this->displayCompatibilityIssues($compatibilityIssues);

        // 7. أمثلة على المشاكل
        $this->newLine();
        $this->info('=== 7. أمثلة على المشاكل ===');
        $examples = $this->getProblemExamples($dateFilter);
        $analysis['details']['examples'] = $examples;
        $this->displayExamples($examples);

        // حفظ التقرير
        File::put($outputPath, json_encode($analysis, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->newLine();
        $this->info("✅ تم حفظ التقرير في: {$outputPath}");

        return 0;
    }

    protected function analyzeSummary(?Carbon $dateFilter): array
    {
        $query = DB::table('tickets');
        
        if ($dateFilter) {
            $query->where('created_at', '>=', $dateFilter);
        }

        $totalTickets = $query->count();
        
        $statusBreakdown = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $withEngineer = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->whereNotNull('assigned_engineer_id')
            ->count();

        $withVisits = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ticket_visits')
                    ->whereColumn('ticket_visits.ticket_id', 'tickets.id');
            })
            ->count();

        return [
            'total_tickets' => $totalTickets,
            'status_breakdown' => $statusBreakdown,
            'with_assigned_engineer' => $withEngineer,
            'with_visits' => $withVisits,
        ];
    }

    protected function analyzeCriticalIssues(?Carbon $dateFilter): array
    {
        $issues = [];

        // Issue 1: تذاكر status = requested لكن فيها assigned_engineer_id
        $issue1 = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'requested')
            ->whereNotNull('assigned_engineer_id')
            ->count();
        
        $issues['requested_with_engineer'] = [
            'count' => $issue1,
            'severity' => 'CRITICAL',
            'description' => 'تذاكر status = requested لكن فيها assigned_engineer_id',
            'impact' => 'لا يمكن عمل accept لهذه التذاكر (لازم status = assign)',
            'solution' => 'تغيير status من requested إلى assign'
        ];

        // Issue 2: Visits مفتوحة في تذاكر status = assign
        $issue2 = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->whereNull('tv.ended_at')
            ->where('t.status', 'assign')
            ->distinct('t.id')
            ->count('t.id');
        
        $issues['assign_with_open_visits'] = [
            'count' => $issue2,
            'severity' => 'CRITICAL',
            'description' => 'تذاكر status = assign مع visits مفتوحة',
            'impact' => 'لا يمكن عمل accept (VisitService::assertNoOpenVisit() سترمي خطأ)',
            'solution' => 'إغلاق الـ visits المفتوحة أو تغيير status'
        ];

        // Issue 3: تذاكر status = assign لكن فيها accepted_at
        $issue3 = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'assign')
            ->whereNotNull('accepted_at')
            ->count();
        
        $issues['assign_with_accepted_at'] = [
            'count' => $issue3,
            'severity' => 'MEDIUM',
            'description' => 'تذاكر status = assign لكن فيها accepted_at',
            'impact' => 'Status غير متسق مع البيانات الفعلية',
            'solution' => 'تغيير status من assign إلى accept'
        ];

        // Issue 4: تذاكر status = accept لكن بدون visits
        $issue4 = DB::table('tickets as t')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->where('t.status', 'accept')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ticket_visits')
                    ->whereColumn('ticket_visits.ticket_id', 't.id');
            })
            ->count();
        
        $issues['accept_without_visits'] = [
            'count' => $issue4,
            'severity' => 'MEDIUM',
            'description' => 'تذاكر status = accept لكن بدون visits',
            'impact' => 'بيانات ناقصة - accept يفترض visit',
            'solution' => 'إنشاء visit أو تعديل status'
        ];

        return $issues;
    }

    protected function analyzeStatusIssues(?Carbon $dateFilter): array
    {
        $issues = [];

        // Status breakdown مع التحقق من consistency
        $statusAnalysis = [];
        
        $statuses = ['requested', 'assign', 'accept', 'need_signature', 'complete', 'incomplete', 'reject', 'transfer'];
        
        foreach ($statuses as $status) {
            $count = DB::table('tickets')
                ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
                ->where('status', $status)
                ->count();

            $statusAnalysis[$status] = [
                'total' => $count,
                'with_assigned_engineer' => DB::table('tickets')
                    ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
                    ->where('status', $status)
                    ->whereNotNull('assigned_engineer_id')
                    ->count(),
                'with_assigned_at' => DB::table('tickets')
                    ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
                    ->where('status', $status)
                    ->whereNotNull('assigned_at')
                    ->count(),
                'with_accepted_at' => DB::table('tickets')
                    ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
                    ->where('status', $status)
                    ->whereNotNull('accepted_at')
                    ->count(),
                'with_completed_at' => DB::table('tickets')
                    ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
                    ->where('status', $status)
                    ->whereNotNull('completed_at')
                    ->count(),
            ];
        }

        $issues['status_breakdown'] = $statusAnalysis;

        // Inconsistencies
        $issues['inconsistencies'] = [
            'requested_with_engineer' => $statusAnalysis['requested']['with_assigned_engineer'],
            'assign_without_assigned_at' => $statusAnalysis['assign']['total'] - $statusAnalysis['assign']['with_assigned_at'],
            'accept_without_accepted_at' => $statusAnalysis['accept']['total'] - $statusAnalysis['accept']['with_accepted_at'],
            'complete_without_completed_at' => $statusAnalysis['complete']['total'] - $statusAnalysis['complete']['with_completed_at'],
        ];

        return $issues;
    }

    protected function analyzeVisitIssues(?Carbon $dateFilter): array
    {
        $issues = [];

        // إجمالي Visits
        $totalVisits = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->count();

        // Visits مفتوحة
        $openVisits = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->whereNull('tv.ended_at')
            ->count();

        // Visits مفتوحة حسب status التذكرة
        $openVisitsByStatus = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->whereNull('tv.ended_at')
            ->select('t.status', DB::raw('count(*) as count'))
            ->groupBy('t.status')
            ->pluck('count', 'status')
            ->toArray();

        // تذاكر مع أكثر من visit مفتوحة
        $ticketsWithMultipleOpenVisits = DB::table('tickets as t')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->select('t.id', DB::raw('count(tv.id) as open_visits_count'))
            ->join('ticket_visits as tv', 't.id', '=', 'tv.ticket_id')
            ->whereNull('tv.ended_at')
            ->groupBy('t.id')
            ->havingRaw('count(tv.id) > 1')
            ->count();

        $issues['summary'] = [
            'total_visits' => $totalVisits,
            'open_visits' => $openVisits,
            'closed_visits' => $totalVisits - $openVisits,
            'open_visits_percentage' => $totalVisits > 0 ? round(($openVisits / $totalVisits) * 100, 2) : 0,
        ];

        $issues['open_visits_by_status'] = $openVisitsByStatus;
        $issues['tickets_with_multiple_open_visits'] = $ticketsWithMultipleOpenVisits;

        // Visits بدون ended_at في تذاكر مكتملة
        $openVisitsInCompletedTickets = DB::table('ticket_visits as tv')
            ->join('tickets as t', 'tv.ticket_id', '=', 't.id')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->whereNull('tv.ended_at')
            ->whereIn('t.status', ['complete', 'need_signature'])
            ->count();

        $issues['open_visits_in_completed_tickets'] = [
            'count' => $openVisitsInCompletedTickets,
            'severity' => 'HIGH',
            'description' => 'Visits مفتوحة في تذاكر مكتملة أو محتاجة توقيع',
            'impact' => 'بيانات غير متسقة',
        ];

        return $issues;
    }

    protected function analyzeTimestampIssues(?Carbon $dateFilter): array
    {
        $issues = [];

        // تذاكر status = assign بدون assigned_at
        $assignWithoutAssignedAt = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'assign')
            ->whereNull('assigned_at')
            ->count();

        // تذاكر status = accept بدون accepted_at
        $acceptWithoutAcceptedAt = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'accept')
            ->whereNull('accepted_at')
            ->count();

        // تذاكر status = complete بدون completed_at
        $completeWithoutCompletedAt = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'complete')
            ->whereNull('completed_at')
            ->count();

        $issues['missing_timestamps'] = [
            'assign_without_assigned_at' => $assignWithoutAssignedAt,
            'accept_without_accepted_at' => $acceptWithoutAcceptedAt,
            'complete_without_completed_at' => $completeWithoutCompletedAt,
        ];

        return $issues;
    }

    protected function analyzeCompatibility(?Carbon $dateFilter): array
    {
        $issues = [];

        // تذاكر لا يمكن accept بسبب status
        $cannotAcceptDueToStatus = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', '!=', 'assign')
            ->whereNotNull('assigned_engineer_id')
            ->count();

        // تذاكر لا يمكن accept بسبب visit مفتوحة
        $cannotAcceptDueToVisit = DB::table('tickets as t')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->where('t.status', 'assign')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('ticket_visits')
                    ->whereColumn('ticket_visits.ticket_id', 't.id')
                    ->whereNull('ticket_visits.ended_at');
            })
            ->count();

        // تذاكر status = requested لكن فيها assigned_engineer_id
        $requestedWithEngineer = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'requested')
            ->whereNotNull('assigned_engineer_id')
            ->count();

        $issues['accept_workflow_blockers'] = [
            'cannot_accept_due_to_status' => $cannotAcceptDueToStatus,
            'cannot_accept_due_to_open_visit' => $cannotAcceptDueToVisit,
            'requested_with_engineer' => $requestedWithEngineer,
        ];

        return $issues;
    }

    protected function getProblemExamples(?Carbon $dateFilter): array
    {
        $examples = [];

        // مثال 1: تذاكر status = requested لكن فيها assigned_engineer_id
        $example1 = DB::table('tickets')
            ->when($dateFilter, fn($q) => $q->where('created_at', '>=', $dateFilter))
            ->where('status', 'requested')
            ->whereNotNull('assigned_engineer_id')
            ->select('id', 'status', 'assigned_engineer_id', 'assigned_at', 'created_at')
            ->limit(5)
            ->get()
            ->map(fn($t) => (array)$t)
            ->toArray();

        $examples['requested_with_engineer'] = $example1;

        // مثال 2: تذاكر status = assign مع visits مفتوحة
        $example2 = DB::table('tickets as t')
            ->join('ticket_visits as tv', 't.id', '=', 'tv.ticket_id')
            ->when($dateFilter, fn($q) => $q->where('t.created_at', '>=', $dateFilter))
            ->where('t.status', 'assign')
            ->whereNull('tv.ended_at')
            ->select('t.id', 't.status', 't.assigned_engineer_id', 'tv.id as visit_id', 'tv.visit_no', 'tv.started_at')
            ->limit(5)
            ->get()
            ->map(fn($t) => (array)$t)
            ->toArray();

        $examples['assign_with_open_visits'] = $example2;

        return $examples;
    }

    // Display methods
    protected function displaySummary(array $summary): void
    {
        $this->info("  • إجمالي التذاكر: {$summary['total_tickets']}");
        $this->info("  • مع assigned_engineer: {$summary['with_assigned_engineer']}");
        $this->info("  • مع visits: {$summary['with_visits']}");
        $this->info("  • Status breakdown:");
        foreach ($summary['status_breakdown'] as $status => $count) {
            $this->line("    - {$status}: {$count}");
        }
    }

    protected function displayCriticalIssues(array $issues): void
    {
        foreach ($issues as $key => $issue) {
            $this->warn("  ⚠️  {$issue['description']}: {$issue['count']}");
            $this->line("     Impact: {$issue['impact']}");
            $this->line("     Solution: {$issue['solution']}");
            $this->newLine();
        }
    }

    protected function displayStatusIssues(array $issues): void
    {
        // Display inconsistencies
        $this->info("  Inconsistencies:");
        foreach ($issues['inconsistencies'] as $key => $count) {
            if ($count > 0) {
                $this->warn("    • {$key}: {$count}");
            }
        }
    }

    protected function displayVisitIssues(array $issues): void
    {
        $this->info("  • إجمالي Visits: {$issues['summary']['total_visits']}");
        $this->info("  • Visits مفتوحة: {$issues['summary']['open_visits']} ({$issues['summary']['open_visits_percentage']}%)");
        $this->info("  • Visits مفتوحة في تذاكر مكتملة: {$issues['open_visits_in_completed_tickets']['count']}");
        $this->info("  • تذاكر مع أكثر من visit مفتوحة: {$issues['tickets_with_multiple_open_visits']}");
    }

    protected function displayTimestampIssues(array $issues): void
    {
        foreach ($issues['missing_timestamps'] as $key => $count) {
            if ($count > 0) {
                $this->warn("  • {$key}: {$count}");
            }
        }
    }

    protected function displayCompatibilityIssues(array $issues): void
    {
        foreach ($issues['accept_workflow_blockers'] as $key => $count) {
            if ($count > 0) {
                $this->warn("  • {$key}: {$count}");
            }
        }
    }

    protected function displayExamples(array $examples): void
    {
        foreach ($examples as $key => $items) {
            $this->info("  {$key}:");
            foreach (array_slice($items, 0, 3) as $item) {
                $this->line("    - Ticket ID: {$item['id']}");
            }
        }
    }
}

