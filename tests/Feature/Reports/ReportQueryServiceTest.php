<?php

namespace Tests\Feature\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Exceptions\ReportCategoryNotConfiguredException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Services\V1\Reports\ReportQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportQueryServiceTest extends TestCase
{
    use BuildsReportGraph, RefreshDatabase;

    private ReportQueryService $service;

    private Customer $customer;

    private Engineer $engineer;

    private Branch $branch;

    private ProductSerial $serial;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ReportQueryService::class);
        $this->seedCategoryOptions();

        $this->customer = $this->makeCustomer();
        $this->engineer = Engineer::factory()->create();
        $this->branch = $this->makeBranch(uniqid('Branch-'));
        $this->serial = $this->makeSerial($this->customer);
    }

    public function test_category_resolution_fails_fast_when_option_missing(): void
    {
        \App\Models\ReceivedByOption::where('code', ReceivedByCategoryEnum::Ppm->value)->forceDelete();

        $this->expectException(ReportCategoryNotConfiguredException::class);

        $this->service->categoryVisitQuery(ReceivedByCategoryEnum::Ppm);
    }

    public function test_category_reports_include_only_their_own_forms(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);

        $categories = [
            ReceivedByCategoryEnum::EmergencyCall,
            ReceivedByCategoryEnum::Installation,
            ReceivedByCategoryEnum::Ppm,
            ReceivedByCategoryEnum::Workshop,
            ReceivedByCategoryEnum::OnCall,
        ];

        $visitsByCategory = [];
        foreach ($categories as $i => $category) {
            $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-0'.($i + 1).' 09:00:00', '2026-07-0'.($i + 1).' 10:00:00', $i + 1);
            $this->makeReportForm($visit, ['received_by' => [$this->categoryId($category)]]);
            $visitsByCategory[$category->value] = $visit->id;
        }

        foreach ($categories as $category) {
            $rows = $this->service->categoryVisitQuery($category)->get();
            $this->assertCount(1, $rows, "Category {$category->value} should return exactly one visit");
            $this->assertSame($visitsByCategory[$category->value], $rows->first()->id);
        }
    }

    public function test_multi_visit_ticket_splits_rows_by_category_and_uses_visit_engineer(): void
    {
        $engineerB = Engineer::factory()->create();

        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch, [
            'assigned_engineer_id' => $this->engineer->id,
            'status' => \App\Enum\TicketStatusEnum::COMPLETE,
        ]);

        $visit1 = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:30:00', 1);
        $this->makeReportForm($visit1, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => false,
        ]);

        $visit2 = $this->makeVisit($ticket, $engineerB, '2026-07-02 09:00:00', '2026-07-02 09:45:00', 2);
        $this->makeReportForm($visit2, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::Workshop)],
            'job_completed' => true,
        ]);

        $emergencyRows = $this->service->categoryVisitQuery(ReceivedByCategoryEnum::EmergencyCall)->get();
        $this->assertCount(1, $emergencyRows);
        $this->assertSame($visit1->id, $emergencyRows->first()->id);

        $workshopRows = $this->service->categoryVisitQuery(ReceivedByCategoryEnum::Workshop)->get();
        $this->assertCount(1, $workshopRows);
        $this->assertSame($visit2->id, $workshopRows->first()->id);

        $emergencyRow = $this->service->transformVisitRow($emergencyRows->first());
        $workshopRow = $this->service->transformVisitRow($workshopRows->first());

        $this->assertSame($this->engineer->id, $emergencyRow['engineer']['id'], 'Row must use the visit engineer, not the assigned ticket engineer');
        $this->assertSame($engineerB->id, $workshopRow['engineer']['id']);

        $this->assertFalse($emergencyRow['job_completed'], 'Completion comes from the form, not the final ticket status');
        $this->assertTrue($workshopRow['job_completed']);

        $this->assertSame(90, $emergencyRow['duration_minutes']);
        $this->assertSame('1h 30m', $emergencyRow['duration']);
    }

    public function test_ppm_report_returns_canonical_kit_maintenance(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 11:00:00');
        $this->makeReportForm($visit, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::Ppm)],
            'materials_used' => [
                ['part_no' => 'BM-1001', 'manufacturing_no' => 'MN-9001', 'description' => 'Filter', 'qty' => 2],
                ['part_no' => 'BM-2002', 'manufacturing_no' => null, 'description' => 'Tubing', 'qty' => 1],
            ],
        ]);

        $rows = $this->service->categoryVisitQuery(ReceivedByCategoryEnum::Ppm)->get();
        $row = $this->service->transformVisitRow($rows->first(), withKitMaintenance: true);

        $this->assertSame([
            ['part_no' => 'BM-1001', 'manufacturing_no' => 'MN-9001', 'description' => 'Filter', 'qty' => 2],
            ['part_no' => 'BM-2002', 'manufacturing_no' => null, 'description' => 'Tubing', 'qty' => 1],
        ], $row['kit_maintenance']);
        $this->assertArrayNotHasKey('mat_no', $row['kit_maintenance'][0]);
        $this->assertArrayNotHasKey('quantity', $row['kit_maintenance'][0]);
    }

    public function test_visitforque_includes_only_urgent_visits_with_real_duration(): void
    {
        $urgentTicket = $this->makeTicket($this->customer, $this->serial, $this->branch, ['priority' => 'urgent']);
        $urgentVisit = $this->makeVisit($urgentTicket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($urgentVisit);

        $normalTicket = $this->makeTicket($this->customer, $this->serial, $this->branch, ['priority' => 'normal']);
        $normalVisit = $this->makeVisit($normalTicket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($normalVisit);

        // Urgent ticket with no visit at all — must not appear
        $this->makeTicket($this->customer, $this->serial, $this->branch, ['priority' => 'urgent']);

        // Urgent ticket with an open (no ended_at) visit — must not appear
        $openTicket = $this->makeTicket($this->customer, $this->serial, $this->branch, ['priority' => 'urgent']);
        $this->makeVisit($openTicket, $this->engineer, '2026-07-01 09:00:00', null);

        $rows = $this->service->visitforqueQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame($urgentVisit->id, $rows->first()->id);
    }

    public function test_labor_hours_groups_by_visit_engineer_and_ticket_branch(): void
    {
        $branchB = $this->makeBranch(uniqid('Branch-'));

        $ticketA = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $this->makeVisit($ticketA, $this->engineer, '2026-07-02 09:00:00', '2026-07-02 11:00:00');

        $ticketB = $this->makeTicket($this->customer, $this->serial, $branchB);
        $this->makeVisit($ticketB, $this->engineer, '2026-07-03 09:00:00', '2026-07-03 10:00:00');

        ['query' => $query] = $this->service->laborHoursQuery(['from_date' => '2026-07-01', 'to_date' => '2026-07-31']);
        $aggregates = $query->get();

        $this->assertCount(2, $aggregates, 'Same engineer across two branches must produce two rows');

        $byBranch = $aggregates->keyBy('assigned_branch_id');
        $this->assertSame(120, (int) $byBranch[$this->branch->id]->total_minutes);
        $this->assertSame(60, (int) $byBranch[$branchB->id]->total_minutes);
        $this->assertSame($this->engineer->id, (int) $byBranch[$this->branch->id]->engineer_id);
    }

    public function test_labor_hours_cross_midnight_counts_only_overlapping_minutes(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $this->makeVisit($ticket, $this->engineer, '2026-07-01 23:30:00', '2026-07-02 01:30:00');

        ['query' => $query] = $this->service->laborHoursQuery(['from_date' => '2026-07-02', 'to_date' => '2026-07-02']);
        $aggregates = $query->get();

        $this->assertCount(1, $aggregates);
        $this->assertSame(90, (int) $aggregates->first()->total_minutes);
    }

    public function test_labor_hours_excludes_open_and_out_of_range_visits(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $this->makeVisit($ticket, $this->engineer, '2026-07-02 09:00:00', null, 1);
        $this->makeVisit($ticket, $this->engineer, '2026-06-01 09:00:00', '2026-06-01 10:00:00', 2);

        ['query' => $query] = $this->service->laborHoursQuery(['from_date' => '2026-07-01', 'to_date' => '2026-07-31']);

        $this->assertCount(0, $query->get());
    }

    public function test_accomplished_work_returns_completed_rows_sorted_fastest_first(): void
    {
        $slowTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $slowVisit = $this->makeVisit($slowTicket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 12:00:00');
        $this->makeReportForm($slowVisit, ['job_completed' => true]);

        $fastTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $fastVisit = $this->makeVisit($fastTicket, $this->engineer, '2026-07-02 09:00:00', '2026-07-02 09:30:00');
        $this->makeReportForm($fastVisit, ['job_completed' => true]);

        $incompleteTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $incompleteVisit = $this->makeVisit($incompleteTicket, $this->engineer, '2026-07-03 09:00:00', '2026-07-03 09:10:00');
        $this->makeReportForm($incompleteVisit, ['job_completed' => false]);

        $rows = $this->service->accomplishedWorkQuery()->get();

        $this->assertCount(2, $rows, 'Incomplete work must be excluded and rows must not be aggregated');
        $this->assertSame([$fastVisit->id, $slowVisit->id], $rows->pluck('id')->all(), 'Rows must be ordered fastest to slowest');
    }

    public function test_unaccomplished_uses_job_completed_false_and_action_reason(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, ['job_completed' => false, 'action' => 'Awaiting spare part']);

        $completedVisit = $this->makeVisit($ticket, $this->engineer, '2026-07-02 09:00:00', '2026-07-02 10:00:00', 2);
        $this->makeReportForm($completedVisit, ['job_completed' => true]);

        $nullActionVisit = $this->makeVisit($ticket, $this->engineer, '2026-07-03 09:00:00', '2026-07-03 10:00:00', 3);
        $this->makeReportForm($nullActionVisit, ['job_completed' => false, 'action' => null]);

        // A merely requested ticket with no submitted form must not appear
        $this->makeTicket($this->customer, $this->serial, $this->branch, ['status' => \App\Enum\TicketStatusEnum::REQUESTED]);

        $rows = $this->service->unaccomplishedQuery()->get()
            ->map(fn ($form) => $this->service->transformUnaccomplishedRow($form));

        $this->assertCount(2, $rows);
        $reasons = $rows->pluck('reason')->sort()->values()->all();
        $this->assertSame(['Awaiting spare part', 'N/A'], $reasons);
    }

    public function test_customer_devices_returns_device_details_and_handles_null_operating_date(): void
    {
        $withDate = $this->service->customerDevicesQuery(['serial_no' => 'SN-001'])->get();
        $row = $this->service->transformCustomerDeviceRow($withDate->first());

        $this->assertSame('Alpha Lab', $row['customer']['name']);
        $this->assertSame('Analyzer X', $row['device']);
        $this->assertSame('SN-001', $row['serial_no']);
        $this->assertSame('AX-100', $row['model']);
        $this->assertSame('Roche', $row['manufacturer']);
        $this->assertSame('2025-01-15', $row['installation_date']);

        $this->makeSerial($this->customer, 'SN-NULL', ['operating_date' => null]);
        $nullRow = $this->service->transformCustomerDeviceRow(
            $this->service->customerDevicesQuery(['serial_no' => 'SN-NULL'])->first()
        );
        $this->assertSame('N/A', $nullRow['installation_date']);
    }

    public function test_customers_data_counts_distinct_customers_per_branch(): void
    {
        $customerB = $this->makeCustomer('Beta Lab');

        $this->customer->branches()->attach($this->branch->id);
        // Duplicate pivot row must not inflate the count
        $this->customer->branches()->attach($this->branch->id);
        $customerB->branches()->attach($this->branch->id);

        $rows = $this->service->customersDataQuery(['branch_id' => $this->branch->id])->get()
            ->map(fn ($branch) => $this->service->transformCustomersDataRow($branch));

        $this->assertCount(1, $rows);
        $this->assertSame($this->branch->id, $rows->first()['branch_id']);
        $this->assertSame(2, $rows->first()['customers_count']);
    }
}
