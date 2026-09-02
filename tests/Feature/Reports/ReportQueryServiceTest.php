<?php

namespace Tests\Feature\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Exceptions\ReportCategoryNotConfiguredException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\TicketVisit;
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
        // Timestamps are stored in UTC while the requested day is a Yemen
        // (UTC+3) calendar day, so Yemen 2026-07-02 spans
        // 2026-07-01 21:00 UTC .. 2026-07-02 20:59:59 UTC. This visit runs
        // Yemen 23:30 on 1 July .. 01:30 on 2 July, so only the 90 minutes
        // after Yemen midnight fall inside the requested day.
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $this->makeVisit($ticket, $this->engineer, '2026-07-01 20:30:00', '2026-07-01 22:30:00');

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

    public function test_accomplished_work_excludes_invalid_and_zero_durations(): void
    {
        // Valid positive duration — the only row that should survive.
        $validTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $validVisit = $this->makeVisit($validTicket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 09:45:00');
        $this->makeReportForm($validVisit, ['job_completed' => true]);

        // Same started_at and ended_at → zero duration.
        $equalTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $equalVisit = $this->makeVisit($equalTicket, $this->engineer, '2026-07-02 09:00:00', '2026-07-02 09:00:00');
        $this->makeReportForm($equalVisit, ['job_completed' => true]);

        // ended_at before started_at → negative duration.
        $negativeTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $negativeVisit = $this->makeVisit($negativeTicket, $this->engineer, '2026-07-03 10:00:00', '2026-07-03 09:00:00');
        $this->makeReportForm($negativeVisit, ['job_completed' => true]);

        // Null ended_at → missing duration.
        $nullEndTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $nullEndVisit = $this->makeVisit($nullEndTicket, $this->engineer, '2026-07-04 09:00:00', null);
        $this->makeReportForm($nullEndVisit, ['job_completed' => true]);

        // Null started_at → missing duration.
        $nullStartTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $nullStartVisit = $this->makeVisit($nullStartTicket, $this->engineer, null, '2026-07-05 09:00:00');
        $this->makeReportForm($nullStartVisit, ['job_completed' => true]);

        // Real timestamp pair whose difference rounds to 0 minutes → sub-minute.
        $subMinuteTicket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $subMinuteVisit = $this->makeVisit($subMinuteTicket, $this->engineer, '2026-07-06 09:00:00', '2026-07-06 09:00:45');
        $this->makeReportForm($subMinuteVisit, ['job_completed' => true]);

        $rows = $this->service->accomplishedWorkQuery()->get();

        $this->assertSame([$validVisit->id], $rows->pluck('id')->all(), 'Only the positive-duration row survives');
        // No surviving row renders as 0h 0m.
        $durations = $rows->map(fn ($visit) => $this->service->formatMinutes(
            $this->service->durationMinutes($visit->started_at, $visit->ended_at)
        ));
        $this->assertNotContains('0h 0m', $durations->all());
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

    public function test_customer_devices_returns_one_row_per_serial_across_organizations(): void
    {
        // One device, three physical serials, each owned by a different customer.
        $product = $this->makeProduct(['device' => 'Shared Device']);
        $orgA = $this->makeClientOrganization('Org A');
        $orgB = $this->makeClientOrganization('Org B');
        $orgC = $this->makeClientOrganization('Org C');

        $this->makeOrganizationSerial($product, $orgA, 'SHARED-1');
        $this->makeOrganizationSerial($product, $orgB, 'SHARED-2');
        $this->makeOrganizationSerial($product, $orgC, 'SHARED-3');

        $rows = $this->service->customerDevicesQuery(['product_id' => $product->id])->get()
            ->map(fn ($serial) => $this->service->transformCustomerDeviceRow($serial));

        $this->assertCount(3, $rows, 'Serial-grain: one product with 3 serials must yield 3 rows');
        $this->assertEqualsCanonicalizing(['SHARED-1', 'SHARED-2', 'SHARED-3'], $rows->pluck('serial_no')->all());
        $this->assertEqualsCanonicalizing(
            [$orgA->name_en, $orgB->name_en, $orgC->name_en],
            $rows->pluck('customer.name')->all()
        );
        // Every row is the same device — the report must not collapse them.
        $this->assertSame(['Shared Device'], $rows->pluck('device')->unique()->values()->all());
    }

    public function test_customer_devices_same_organization_multiple_serials_returns_multiple_rows(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('One Org');
        $this->makeOrganizationSerial($product, $org, 'ONE-1');
        $this->makeOrganizationSerial($product, $org, 'ONE-2');

        $rows = $this->service->customerDevicesQuery(['product_id' => $product->id])->get();

        $this->assertCount(2, $rows, 'Same customer owning 2 serials of one product must yield 2 rows');
    }

    public function test_customer_devices_filter_by_product_returns_all_its_serials(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('Filter Org');
        $this->makeOrganizationSerial($product, $org, 'PROD-1');
        $this->makeOrganizationSerial($product, $org, 'PROD-2');

        // A serial of an unrelated product must not appear.
        $otherProduct = $this->makeProduct(['device' => 'Other Device']);
        $this->makeOrganizationSerial($otherProduct, $org, 'OTHER-1');

        $rows = $this->service->customerDevicesQuery(['product_id' => $product->id])->get();

        $this->assertEqualsCanonicalizing(['PROD-1', 'PROD-2'], $rows->pluck('serial_number')->all());
    }

    public function test_customer_devices_filter_by_product_serial_id_returns_single_row(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('Serial Org');
        $target = $this->makeOrganizationSerial($product, $org, 'PS-TARGET');
        $this->makeOrganizationSerial($product, $org, 'PS-OTHER');

        $rows = $this->service->customerDevicesQuery(['product_serial_id' => $target->id])->get();

        $this->assertCount(1, $rows);
        $this->assertSame($target->id, $rows->first()->id);
        $this->assertSame('PS-TARGET', $rows->first()->serial_number);
    }

    public function test_customer_devices_date_filter_includes_in_range_and_null_dates(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('Dated Devices Org');
        $this->makeOrganizationSerial($product, $org, 'D-IN', ['operating_date' => '2026-06-15']);
        $this->makeOrganizationSerial($product, $org, 'D-OUT', ['operating_date' => '2026-08-15']);
        $this->makeOrganizationSerial($product, $org, 'D-NULL', ['operating_date' => null]);

        $rows = $this->service->customerDevicesQuery([
            'product_id' => $product->id,
            'from_date' => '2026-06-01',
            'to_date' => '2026-06-30',
        ])->get();

        // In-range serial plus null-date serial are kept; only the out-of-range
        // dated serial is excluded. A mandatory UI date range must never hide
        // legacy/null-date owned devices.
        $this->assertEqualsCanonicalizing(['D-IN', 'D-NULL'], $rows->pluck('serial_number')->all());
    }

    public function test_customer_devices_from_date_only_keeps_null_dates(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('From Only Org');
        $this->makeOrganizationSerial($product, $org, 'F-AFTER', ['operating_date' => '2026-06-15']);
        $this->makeOrganizationSerial($product, $org, 'F-BEFORE', ['operating_date' => '2026-01-01']);
        $this->makeOrganizationSerial($product, $org, 'F-NULL', ['operating_date' => null]);

        $rows = $this->service->customerDevicesQuery([
            'product_id' => $product->id,
            'from_date' => '2026-06-01',
        ])->get();

        $this->assertEqualsCanonicalizing(['F-AFTER', 'F-NULL'], $rows->pluck('serial_number')->all());
    }

    public function test_customer_devices_to_date_only_keeps_null_dates(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('To Only Org');
        $this->makeOrganizationSerial($product, $org, 'T-BEFORE', ['operating_date' => '2026-01-01']);
        $this->makeOrganizationSerial($product, $org, 'T-AFTER', ['operating_date' => '2026-08-15']);
        $this->makeOrganizationSerial($product, $org, 'T-NULL', ['operating_date' => null]);

        $rows = $this->service->customerDevicesQuery([
            'product_id' => $product->id,
            'to_date' => '2026-07-30',
        ])->get();

        $this->assertEqualsCanonicalizing(['T-BEFORE', 'T-NULL'], $rows->pluck('serial_number')->all());
    }

    public function test_customer_devices_product_serial_id_returns_null_date_serial_under_date_range(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('Null Serial Org');
        $target = $this->makeOrganizationSerial($product, $org, 'NULL-TARGET', ['operating_date' => null]);

        $rows = $this->service->customerDevicesQuery([
            'product_serial_id' => $target->id,
            'from_date' => '0001-01-01',
            'to_date' => '2026-07-30',
        ])->get();

        $this->assertCount(1, $rows);
        $this->assertSame($target->id, $rows->first()->id);
    }

    public function test_customer_devices_customer_column_is_client_organization_name(): void
    {
        $product = $this->makeProduct();
        $org = $this->makeClientOrganization('Display Org');
        $serial = $this->makeOrganizationSerial($product, $org, 'DISP-1');

        $row = $this->service->transformCustomerDeviceRow(
            $this->service->customerDevicesQuery(['product_serial_id' => $serial->id])->first()
        );

        $this->assertSame($org->name_en, $row['customer']['name']);
        $this->assertSame($org->id, $row['customer']['id']);
    }

    public function test_customers_data_counts_client_organizations_through_linked_branches(): void
    {
        $orgA = $this->makeClientOrganization('Alpha Org');
        $orgB = $this->makeClientOrganization('Beta Org');
        $this->makeCustomerBranch($this->branch, $orgA, 'Alpha HQ');
        $this->makeCustomerBranch($this->branch, $orgB, 'Beta HQ');

        $rows = $this->service->customersDataQuery(['branch_id' => $this->branch->id])->get()
            ->map(fn ($branch) => $this->service->transformCustomersDataRow($branch));

        $this->assertCount(1, $rows);
        $this->assertSame($this->branch->id, $rows->first()['branch_id']);
        $this->assertSame(2, $rows->first()['customers_count']);
    }

    public function test_customers_data_returns_vendor_branches_only_and_excludes_customer_branches(): void
    {
        $customerBranch = $this->makeCustomerBranch($this->branch, null, 'Head Office');

        $rows = $this->service->customersDataQuery()->get()
            ->map(fn ($branch) => $this->service->transformCustomersDataRow($branch));

        $branchIds = $rows->pluck('branch_id');
        $this->assertContains($this->branch->id, $branchIds, 'Vendor branch must be a report row');
        $this->assertNotContains($customerBranch->id, $branchIds, 'Customer branch must not be a report row');
    }

    public function test_customers_data_counts_distinct_organizations_once_across_duplicate_branches(): void
    {
        $org = $this->makeClientOrganization('Multi Branch Org');
        // Same organization owns two customer branches under the same vendor.
        $this->makeCustomerBranch($this->branch, $org, 'Branch A');
        $this->makeCustomerBranch($this->branch, $org, 'Branch B');

        $row = $this->service->customersDataQuery(['branch_id' => $this->branch->id])->get()
            ->map(fn ($branch) => $this->service->transformCustomersDataRow($branch))
            ->first();

        $this->assertSame(1, $row['customers_count']);
    }

    public function test_customers_data_branch_id_filter_targets_vendor_branch(): void
    {
        $otherVendor = $this->makeBranch('Sana\'a');
        $org = $this->makeClientOrganization('Linked Org');
        $this->makeCustomerBranch($this->branch, $org, 'Linked');

        $rows = $this->service->customersDataQuery(['branch_id' => $this->branch->id])->get()
            ->map(fn ($branch) => $this->service->transformCustomersDataRow($branch));

        $this->assertCount(1, $rows);
        $this->assertSame($this->branch->id, $rows->first()['branch_id']);
        $this->assertNotContains($otherVendor->id, $rows->pluck('branch_id'));
    }

    /**
     * Customers Data is a CURRENT-STATE linkage report, not an activity
     * report: it answers "who are this branch's customers today". A date range
     * — which the dashboard used to send on every request — must never change
     * the count, otherwise the number on screen stops matching the per-branch
     * export and the Organizations page it mirrors.
     */
    public function test_customers_data_ignores_date_filters(): void
    {
        $org = $this->makeClientOrganization('Dated Org');
        $customerBranch = $this->makeCustomerBranch($this->branch, $org, 'Dated Branch');
        $customerBranch->forceFill(['created_at' => '2026-03-10 12:00:00'])->save();

        $countFor = fn (array $filters) => $this->service->customersDataQuery($filters)
            ->get()
            ->map(fn ($branch) => $this->service->transformCustomersDataRow($branch))
            ->firstWhere('branch_id', $this->branch->id)['customers_count'];

        $noDates = $countFor(['branch_id' => $this->branch->id]);
        $inRange = $countFor([
            'branch_id' => $this->branch->id,
            'from_date' => '2026-03-01',
            'to_date' => '2026-03-31',
        ]);
        $outOfRange = $countFor([
            'branch_id' => $this->branch->id,
            'from_date' => '2026-04-01',
            'to_date' => '2026-04-30',
        ]);

        $this->assertSame(1, $noDates);
        $this->assertSame(1, $inRange);
        $this->assertSame(1, $outOfRange, 'A date range outside the link date must not reduce the count');
    }

    public function test_branch_customers_query_ignores_date_filters(): void
    {
        $org = $this->makeClientOrganization('Dated Org');
        $customerBranch = $this->makeCustomerBranch($this->branch, $org, 'Dated Branch');
        $customerBranch->forceFill(['created_at' => '2026-03-10 12:00:00'])->save();

        $organizations = $this->service->branchCustomersQuery($this->branch)->get();

        $this->assertTrue($organizations->contains('id', $org->id));
    }

    public function test_branch_customers_query_returns_distinct_client_organizations(): void
    {
        $orgA = $this->makeClientOrganization('Alpha Org');
        $orgB = $this->makeClientOrganization('Beta Org');

        // orgA owns two linked branches under the vendor → still returned once.
        $this->makeCustomerBranch($this->branch, $orgA, 'Branch A');
        $this->makeCustomerBranch($this->branch, $orgA, 'Branch B');
        $this->makeCustomerBranch($this->branch, $orgB, 'Branch C');

        $organizations = $this->service->branchCustomersQuery($this->branch)->get();

        $this->assertCount(2, $organizations);
        $this->assertEqualsCanonicalizing(
            [$orgA->id, $orgB->id],
            $organizations->pluck('id')->all()
        );
    }

    public function test_visit_reports_filter_by_client_organization_id(): void
    {
        // Farooq Hospital: seeded customer, one completed emergency visit.
        $farooqVisit = $this->makeCompletedEmergencyVisit($this->customer, $this->serial);

        // Another Hospital: a different client organization with its own visit.
        $another = $this->makeCustomer('Another Hospital');
        $anotherSerial = $this->makeSerial($another, 'SN-OTHER');
        $this->makeCompletedEmergencyVisit($another, $anotherSerial);

        $farooqOrgId = $this->customer->organization_id;

        $viaOrganizationId = $this->service
            ->categoryVisitQuery(ReceivedByCategoryEnum::EmergencyCall, ['organization_id' => $farooqOrgId])
            ->get();
        $viaCustomerId = $this->service
            ->categoryVisitQuery(ReceivedByCategoryEnum::EmergencyCall, ['customer_id' => $farooqOrgId])
            ->get();

        // Both parameter names filter to the same single Farooq visit.
        $this->assertSame([$farooqVisit->id], $viaOrganizationId->pluck('id')->all());
        $this->assertSame([$farooqVisit->id], $viaCustomerId->pluck('id')->all());
    }

    public function test_visit_row_customer_display_is_client_organization_name(): void
    {
        $visit = $this->makeCompletedEmergencyVisit($this->customer, $this->serial);

        $row = $this->service->transformVisitRow(
            $this->service->categoryVisitQuery(ReceivedByCategoryEnum::EmergencyCall)->find($visit->id)
        );

        // Customer column is the organization name, never the contact name.
        $this->assertSame($this->customer->organization->name_en, $row['customer']['name']);
        $this->assertSame($this->customer->organization_id, $row['customer']['id']);
        $this->assertNotSame($this->customer->employee->name, $row['customer']['name']);
    }

    public function test_customer_devices_filter_by_client_organization(): void
    {
        $another = $this->makeCustomer('Another Hospital');
        $this->makeSerial($another, 'SN-OTHER');

        $rows = $this->service
            ->customerDevicesQuery(['customer_id' => $this->customer->organization_id])
            ->get();

        $this->assertGreaterThan(0, $rows->count());
        $this->assertTrue(
            $rows->every(fn ($serial) => $serial->organization_id === $this->customer->organization_id),
            'Customer Devices must only return devices of the filtered client organization'
        );
    }

    public function test_unaccomplished_filter_by_client_organization(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, ['job_completed' => false, 'action' => 'Pending part']);

        $another = $this->makeCustomer('Another Hospital');
        $anotherSerial = $this->makeSerial($another, 'SN-OTHER');
        $anotherTicket = $this->makeTicket($another, $anotherSerial, $this->branch);
        $anotherVisit = $this->makeVisit($anotherTicket, $this->engineer, '2026-07-02 09:00:00', '2026-07-02 10:00:00');
        $this->makeReportForm($anotherVisit, ['job_completed' => false, 'action' => 'Pending part']);

        $rows = $this->service
            ->unaccomplishedQuery(['organization_id' => $this->customer->organization_id])
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame($visit->id, $rows->first()->ticket_visit_id);
    }

    private function makeCompletedEmergencyVisit(Customer $customer, ProductSerial $serial): TicketVisit
    {
        $ticket = $this->makeTicket($customer, $serial, $this->branch, ['priority' => 'urgent']);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => true,
        ]);

        return $visit;
    }
}
