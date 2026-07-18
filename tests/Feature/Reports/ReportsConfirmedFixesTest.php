<?php

namespace Tests\Feature\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\User;
use App\Services\V1\Reports\ReportQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Regression cover for the confirmed reports fixes:
 *  1. customer.id always means organizations.id (never customers.id)
 *  2. Customers Data ignores from_date/to_date (current-state report)
 *  3. Report-safe branch options endpoint (report-show, not branch-show)
 *  4. Unaccomplished honours product_serial_id
 */
class ReportsConfirmedFixesTest extends TestCase
{
    use BuildsReportGraph, RefreshDatabase;

    private User $user;

    private Customer $customer;

    private Engineer $engineer;

    private Branch $branch;

    private ProductSerial $serial;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['report-show', 'download-report', 'branch-show'] as $permission) {
            Permission::create([
                'name' => $permission,
                'slug_en' => $permission,
                'slug_ar' => $permission,
                'guard_name' => 'api',
            ]);
        }

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->givePermissionTo(['report-show', 'download-report']);

        $this->seedCategoryOptions();

        // Offset the organizations sequence so customers.id and
        // organizations.id can never coincide — otherwise the assertions below
        // would pass even if the old customers.id fallback came back.
        foreach (range(1, 3) as $i) {
            $this->makeClientOrganization('Sequence Offset '.$i);
        }

        $this->customer = $this->makeCustomer();
        $this->engineer = Engineer::factory()->create();
        $this->branch = $this->makeBranch(uniqid('Branch-'));
        $this->serial = $this->makeSerial($this->customer);
    }

    private function actAsReportUser(): void
    {
        Sanctum::actingAs($this->user);
    }

    private function reports(): ReportQueryService
    {
        return app(ReportQueryService::class);
    }

    // -----------------------------------------------------------------
    // 1. customer.id semantics
    // -----------------------------------------------------------------

    public function test_visit_row_customer_id_is_the_client_organization_id(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => true,
        ]);

        $row = $this->reports()->transformVisitRow(
            $this->reports()->categoryVisitQuery(ReceivedByCategoryEnum::EmergencyCall)->firstOrFail()
        );

        $this->assertNotSame($this->customer->id, $this->customer->organization_id);
        $this->assertSame($this->customer->organization_id, $row['customer']['id']);
        $this->assertNotSame($this->customer->id, $row['customer']['id']);
    }

    public function test_unaccomplished_row_customer_id_is_the_client_organization_id(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, ['job_completed' => false, 'action' => 'Awaiting spare part']);

        $row = $this->reports()->transformUnaccomplishedRow(
            $this->reports()->unaccomplishedQuery()->firstOrFail()
        );

        $this->assertNotSame($this->customer->id, $this->customer->organization_id);
        $this->assertSame($this->customer->organization_id, $row['customer']['id']);
        $this->assertNotSame($this->customer->id, $row['customer']['id']);
    }

    /**
     * customers.organization_id is NOT NULL, so the real-world "customer with
     * no organization" case is a soft-deleted organization. That is exactly
     * where the old `?? $ticket->customer->id` fallback leaked a customers.id
     * into a field the frontend round-trips as an organization ID.
     */
    public function test_customer_id_is_null_and_never_the_customer_id_when_organization_is_missing(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => false,
            'action' => 'Pending',
        ]);

        $customerId = $this->customer->id;
        $this->customer->organization->delete();

        $visitRow = $this->reports()->transformVisitRow(
            $this->reports()->categoryVisitQuery(ReceivedByCategoryEnum::EmergencyCall)->firstOrFail()
        );
        $unaccomplishedRow = $this->reports()->transformUnaccomplishedRow(
            $this->reports()->unaccomplishedQuery()->firstOrFail()
        );

        $this->assertNull($visitRow['customer']['id']);
        $this->assertNull($unaccomplishedRow['customer']['id']);
        $this->assertNotSame($customerId, $visitRow['customer']['id']);
        $this->assertNotSame($customerId, $unaccomplishedRow['customer']['id']);
    }

    // -----------------------------------------------------------------
    // 2. Customers Data is date-independent
    // -----------------------------------------------------------------

    public function test_customers_data_count_is_identical_with_and_without_a_date_range(): void
    {
        // Linked well before any range the UI would send.
        $organization = $this->makeClientOrganization('Legacy Client');
        $linkedBranch = $this->makeCustomerBranch($this->branch, $organization);
        $linkedBranch->forceFill(['created_at' => '2019-03-04 10:00:00'])->save();

        $this->actAsReportUser();

        $withoutDates = $this->getJson('/api/v1/dashboard/reports/customers-data')
            ->assertOk()->json('data.data');

        $withDates = $this->getJson(
            '/api/v1/dashboard/reports/customers-data?from_date=2026-07-01&to_date=2026-07-31'
        )->assertOk()->json('data.data');

        $this->assertSame($withoutDates, $withDates);
        $this->assertSame(1, collect($withoutDates)->firstWhere('branch_id', $this->branch->id)['customers_count']);
    }

    public function test_branch_customers_export_row_count_equals_customers_count(): void
    {
        $first = $this->makeClientOrganization('Client A');
        $second = $this->makeClientOrganization('Client B');
        $this->makeCustomerBranch($this->branch, $first, 'A HQ');
        $this->makeCustomerBranch($this->branch, $first, 'A Lab');   // duplicate link, one org
        $this->makeCustomerBranch($this->branch, $second, 'B HQ');
        Branch::where('organization_id', $first->id)
            ->update(['created_at' => '2019-01-01 00:00:00']);

        $this->actAsReportUser();

        $count = collect(
            $this->getJson('/api/v1/dashboard/reports/customers-data?from_date=2026-07-01&to_date=2026-07-31')
                ->assertOk()->json('data.data')
        )->firstWhere('branch_id', $this->branch->id)['customers_count'];

        $response = $this->get(
            "/api/v1/dashboard/reports/customers-data/{$this->branch->id}/export?from_date=2026-07-01&to_date=2026-07-31"
        )->assertOk();

        $this->assertSame(2, $count);
        $this->assertSame($count, $this->exportDataRowCount($response));
    }

    public function test_customers_data_branch_filter_still_works(): void
    {
        $otherBranch = $this->makeBranch(uniqid('Other-'));
        $this->makeCustomerBranch($this->branch, $this->makeClientOrganization('Only Here'));

        $this->actAsReportUser();

        $rows = $this->getJson('/api/v1/dashboard/reports/customers-data?branch_id='.$this->branch->id)
            ->assertOk()->json('data.data');

        $this->assertCount(1, $rows);
        $this->assertSame($this->branch->id, $rows[0]['branch_id']);
        $this->assertNotContains($otherBranch->id, array_column($rows, 'branch_id'));
    }

    public function test_other_operational_reports_still_honour_date_filters(): void
    {
        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch);
        $inRange = $this->makeVisit($ticket, $this->engineer, '2026-07-10 09:00:00', '2026-07-10 10:00:00');
        $this->makeReportForm($inRange, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => true,
        ]);

        $outOfRange = $this->makeVisit($ticket, $this->engineer, '2026-01-10 09:00:00', '2026-01-10 10:00:00');
        $this->makeReportForm($outOfRange, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => true,
        ]);

        $this->actAsReportUser();

        $all = $this->getJson('/api/v1/dashboard/reports/emergency')->assertOk()->json('data.total');
        $filtered = $this->getJson(
            '/api/v1/dashboard/reports/emergency?from_date=2026-07-01&to_date=2026-07-31'
        )->assertOk()->json('data.total');

        $this->assertSame(2, $all);
        $this->assertSame(1, $filtered);
    }

    // -----------------------------------------------------------------
    // 3. Report-safe branch options endpoint
    // -----------------------------------------------------------------

    public function test_report_show_only_user_can_load_branch_options_without_branch_show(): void
    {
        $reportsOnly = User::factory()->create(['is_active' => true]);
        $reportsOnly->givePermissionTo('report-show');
        $this->assertFalse($reportsOnly->hasPermissionTo('branch-show'));

        Sanctum::actingAs($reportsOnly);

        $response = $this->getJson('/api/v1/dashboard/reports/filter-options/branches')->assertOk();

        $this->assertContains($this->branch->id, array_column($response->json('data'), 'id'));
    }

    public function test_branch_options_endpoint_rejects_user_without_report_show(): void
    {
        $noReports = User::factory()->create(['is_active' => true]);
        $noReports->givePermissionTo('branch-show');

        Sanctum::actingAs($noReports);

        $this->getJson('/api/v1/dashboard/reports/filter-options/branches')->assertForbidden();
    }

    public function test_branch_options_returns_vendor_branches_with_id_and_names(): void
    {
        $customerBranch = $this->makeCustomerBranch($this->branch, $this->makeClientOrganization('Client Co'));

        $this->actAsReportUser();

        $data = $this->getJson('/api/v1/dashboard/reports/filter-options/branches')
            ->assertOk()->json('data');

        $ids = array_column($data, 'id');
        $this->assertContains($this->branch->id, $ids);
        $this->assertNotContains($customerBranch->id, $ids, 'Customer branches must not appear in report filters');
        $this->assertArrayHasKey('name_en', $data[0]);
        $this->assertArrayHasKey('name_ar', $data[0]);
    }

    // -----------------------------------------------------------------
    // 4. Unaccomplished product_serial_id filter
    // -----------------------------------------------------------------

    public function test_unaccomplished_filters_by_product_serial_id(): void
    {
        $otherSerial = $this->makeSerial($this->customer, 'SN-OTHER');

        $this->makeUnaccomplishedFor($this->serial, 'Waiting on part A');
        $this->makeUnaccomplishedFor($otherSerial, 'Waiting on part B');

        $this->actAsReportUser();

        $rows = $this->getJson(
            '/api/v1/dashboard/reports/unaccomplished?product_serial_id='.$this->serial->id
        )->assertOk()->json('data.data');

        $this->assertCount(1, $rows);
        $this->assertSame($this->serial->serial_number, $rows[0]['serial_no']);
    }

    public function test_unaccomplished_product_id_and_serial_no_filters_still_work(): void
    {
        $otherSerial = $this->makeSerial($this->customer, 'SN-OTHER');

        $this->makeUnaccomplishedFor($this->serial, 'Waiting on part A');
        $this->makeUnaccomplishedFor($otherSerial, 'Waiting on part B');

        $this->actAsReportUser();

        $byProduct = $this->getJson(
            '/api/v1/dashboard/reports/unaccomplished?product_id='.$otherSerial->product_id
        )->assertOk()->json('data.data');

        $bySerialNo = $this->getJson(
            '/api/v1/dashboard/reports/unaccomplished?serial_no=SN-OTHER'
        )->assertOk()->json('data.data');

        $this->assertCount(1, $byProduct);
        $this->assertSame('SN-OTHER', $byProduct[0]['serial_no']);
        $this->assertCount(1, $bySerialNo);
        $this->assertSame('SN-OTHER', $bySerialNo[0]['serial_no']);
    }

    private function makeUnaccomplishedFor(ProductSerial $serial, string $action): void
    {
        $ticket = $this->makeTicket($this->customer, $serial, $this->branch);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit, ['job_completed' => false, 'action' => $action]);
    }

    /**
     * Data rows in a downloaded export, excluding the heading row and any
     * trailing blank rows.
     */
    private function exportDataRowCount(\Illuminate\Testing\TestResponse $response): int
    {
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

        return collect($sheet->toArray())
            ->slice(1)
            ->filter(fn ($row) => ! empty(array_filter($row)))
            ->count();
    }
}
