<?php

namespace Tests\Feature\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\ProductSerial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OperationalReportsEndpointsTest extends TestCase
{
    use BuildsReportGraph, RefreshDatabase;

    private const LIST_ENDPOINTS = [
        '/api/v1/dashboard/reports/emergency',
        '/api/v1/dashboard/reports/visitforque',
        '/api/v1/dashboard/reports/installation',
        '/api/v1/dashboard/reports/ppm',
        '/api/v1/dashboard/reports/workshop',
        '/api/v1/dashboard/reports/bycall',
        '/api/v1/dashboard/reports/labor-hours',
        '/api/v1/dashboard/reports/accomplished-less-labor',
        '/api/v1/dashboard/reports/unaccomplished',
        '/api/v1/dashboard/reports/customer-devices',
        '/api/v1/dashboard/reports/customers-data',
    ];

    private User $user;

    private Customer $customer;

    private Engineer $engineer;

    private Branch $branch;

    private Branch $customerBranch;

    private ProductSerial $serial;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['report-show', 'download-report', 'organization-show'] as $permission) {
            Permission::create([
                'name' => $permission,
                'slug_en' => $permission,
                'slug_ar' => $permission,
                'guard_name' => 'api',
            ]);
        }

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->givePermissionTo(['report-show', 'download-report', 'organization-show']);

        $this->seedCategoryOptions();

        $this->customer = $this->makeCustomer();
        $this->engineer = Engineer::factory()->create();
        $this->branch = $this->makeBranch(uniqid('Branch-'));
        $this->serial = $this->makeSerial($this->customer);
        // The client organization is linked to a BioLab branch by owning a
        // customer branch whose biolab_branch_id points at it. This is what the
        // dashboard Customers page (organizations endpoint) counts.
        $this->customerBranch = $this->makeCustomerBranch($this->branch, $this->customer->organization);

        $ticket = $this->makeTicket($this->customer, $this->serial, $this->branch, ['priority' => 'urgent']);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:30:00');
        $this->makeReportForm($visit, [
            'received_by' => [
                $this->categoryId(ReceivedByCategoryEnum::EmergencyCall),
                $this->categoryId(ReceivedByCategoryEnum::Ppm),
            ],
            'job_completed' => true,
            'materials_used' => [
                ['part_no' => 'BM-1001', 'manufacturing_no' => 'MN-9001', 'description' => 'Filter', 'qty' => 2],
                ['part_no' => 'BM-2002', 'manufacturing_no' => 'MN-9002', 'description' => 'Tubing', 'qty' => 1],
            ],
        ]);
    }

    public function test_all_list_endpoints_return_success(): void
    {
        Sanctum::actingAs($this->user);

        foreach (self::LIST_ENDPOINTS as $endpoint) {
            $response = $this->getJson($endpoint.'?from_date=2026-07-01&to_date=2026-07-31');
            $response->assertOk();
            $this->assertSame('success', $response->json('statusMessage') ?? $response->json('status_message'), "Endpoint {$endpoint} failed");
        }
    }

    public function test_list_endpoints_require_report_show_permission(): void
    {
        $unauthorized = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($unauthorized);

        $this->getJson('/api/v1/dashboard/reports/emergency')->assertStatus(403);
        $this->getJson('/api/v1/dashboard/reports/emergency/export')->assertStatus(403);
    }

    public function test_emergency_filters_by_client_organization_and_displays_org_name(): void
    {
        Sanctum::actingAs($this->user);

        // A second client organization with its own emergency visit.
        $another = $this->makeCustomer('Another Hospital');
        $anotherSerial = $this->makeSerial($another, 'SN-ANOTHER');
        $anotherTicket = $this->makeTicket($another, $anotherSerial, $this->branch, ['priority' => 'urgent']);
        $anotherVisit = $this->makeVisit($anotherTicket, $this->engineer, '2026-07-05 09:00:00', '2026-07-05 10:00:00');
        $this->makeReportForm($anotherVisit, [
            'received_by' => [$this->categoryId(ReceivedByCategoryEnum::EmergencyCall)],
            'job_completed' => true,
        ]);

        $orgId = $this->customer->organization_id;

        foreach (['organization_id', 'customer_id'] as $param) {
            $response = $this->getJson('/api/v1/dashboard/reports/emergency?'.$param.'='.$orgId);
            $response->assertOk();

            $rows = collect($response->json('data.data'));
            $this->assertCount(1, $rows, "Filtering by {$param} must return only the matching org's rows");
            $this->assertSame('SN-001', $rows->first()['serial_no']);
            // Customer column shows the client organization name.
            $this->assertSame(
                $this->customer->organization->name_en,
                $rows->first()['customer']['name']
            );
        }
    }

    public function test_emergency_list_returns_expected_row_shape(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson('/api/v1/dashboard/reports/emergency');
        $response->assertOk();

        $row = $response->json('data.data.0');
        $this->assertNotNull($row, 'Emergency report should contain the seeded visit');
        $this->assertSame('SN-001', $row['serial_no']);
        $this->assertSame($this->engineer->id, $row['engineer']['id']);
        $this->assertTrue($row['job_completed']);
        $this->assertSame(90, $row['duration_minutes']);
        $this->assertSame('1h 30m', $row['duration']);
    }

    public function test_ppm_list_returns_kit_maintenance_array(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson('/api/v1/dashboard/reports/ppm');
        $response->assertOk();

        $kit = $response->json('data.data.0.kit_maintenance');
        $this->assertCount(2, $kit);
        $this->assertSame('BM-1001', $kit[0]['part_no']);
        $this->assertSame('MN-9001', $kit[0]['manufacturing_no']);
        $this->assertSame('Filter', $kit[0]['description']);
        $this->assertSame(2, $kit[0]['qty']);
    }

    public function test_customer_devices_endpoint_returns_one_row_per_serial(): void
    {
        Sanctum::actingAs($this->user);

        // One device with two serials owned by two different customers.
        $product = $this->makeProduct(['device' => 'Multi Serial Device']);
        $orgA = $this->makeClientOrganization('Endpoint Org A');
        $orgB = $this->makeClientOrganization('Endpoint Org B');
        $this->makeOrganizationSerial($product, $orgA, 'EP-1');
        $this->makeOrganizationSerial($product, $orgB, 'EP-2');

        $response = $this->getJson('/api/v1/dashboard/reports/customer-devices?product_id='.$product->id);
        $response->assertOk();

        $rows = collect($response->json('data.data'));
        $this->assertCount(2, $rows, 'Endpoint must return one row per serial, not one per product');
        $this->assertEqualsCanonicalizing(['EP-1', 'EP-2'], $rows->pluck('serial_no')->all());
        $this->assertEqualsCanonicalizing(
            [$orgA->name_en, $orgB->name_en],
            $rows->pluck('customer.name')->all()
        );
    }

    public function test_customer_devices_includes_null_date_serials_under_mandatory_date_range(): void
    {
        Sanctum::actingAs($this->user);

        $product = $this->makeProduct(['device' => 'Legacy Device']);
        $org = $this->makeClientOrganization('Legacy Org');
        $this->makeOrganizationSerial($product, $org, 'DATED', ['operating_date' => '2026-06-15']);
        $this->makeOrganizationSerial($product, $org, 'NULL-A', ['operating_date' => null]);
        $this->makeOrganizationSerial($product, $org, 'NULL-B', ['operating_date' => null]);

        // The frontend always sends a date range, e.g. from_date=0001-01-01.
        $response = $this->getJson(
            '/api/v1/dashboard/reports/customer-devices?product_id='.$product->id.'&from_date=0001-01-01&to_date=2026-07-30'
        );
        $response->assertOk();

        $rows = collect($response->json('data.data'));
        $this->assertEqualsCanonicalizing(['DATED', 'NULL-A', 'NULL-B'], $rows->pluck('serial_no')->all());
        // Null installation dates still render as N/A.
        $nullRow = $rows->firstWhere('serial_no', 'NULL-A');
        $this->assertSame('N/A', $nullRow['installation_date']);
    }

    public function test_customer_devices_export_includes_null_date_serials_matching_json(): void
    {
        Sanctum::actingAs($this->user);

        $product = $this->makeProduct(['device' => 'Legacy Export Device']);
        $org = $this->makeClientOrganization('Legacy Export Org');
        $this->makeOrganizationSerial($product, $org, 'X-DATED', ['operating_date' => '2026-06-15']);
        $this->makeOrganizationSerial($product, $org, 'X-NULL-1', ['operating_date' => null]);
        $this->makeOrganizationSerial($product, $org, 'X-NULL-2', ['operating_date' => null]);

        $response = $this->get(
            '/api/v1/dashboard/reports/customer-devices/export?product_id='.$product->id.'&from_date=0001-01-01&to_date=2026-07-30'
        );
        $response->assertOk();

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $dataRows = collect($sheet->toArray())->slice(1)->filter(fn ($r) => ! empty(array_filter($r)))->values();

        $this->assertCount(3, $dataRows, 'Export must include null-date serials under a mandatory date range');
        $this->assertEqualsCanonicalizing(
            ['X-DATED', 'X-NULL-1', 'X-NULL-2'],
            $dataRows->map(fn ($r) => $r[2])->all()
        );
    }

    public function test_customer_devices_export_is_one_row_per_serial(): void
    {
        Sanctum::actingAs($this->user);

        $product = $this->makeProduct(['device' => 'Exported Device']);
        $orgA = $this->makeClientOrganization('Export Org A');
        $orgB = $this->makeClientOrganization('Export Org B');
        $orgC = $this->makeClientOrganization('Export Org C');
        $this->makeOrganizationSerial($product, $orgA, 'EXP-1');
        $this->makeOrganizationSerial($product, $orgB, 'EXP-2');
        $this->makeOrganizationSerial($product, $orgC, 'EXP-3');

        $response = $this->get('/api/v1/dashboard/reports/customer-devices/export?product_id='.$product->id);
        $response->assertOk();

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $dataRows = collect($sheet->toArray())->slice(1)->filter(fn ($r) => ! empty(array_filter($r)))->values();

        $this->assertCount(3, $dataRows, 'Export must contain one row per serial');
        $serials = $dataRows->map(fn ($r) => $r[2])->all();
        $this->assertEqualsCanonicalizing(['EXP-1', 'EXP-2', 'EXP-3'], $serials);
    }

    public function test_customer_devices_filter_by_organization_returns_only_its_serials(): void
    {
        Sanctum::actingAs($this->user);

        $product = $this->makeProduct(['device' => 'Filtered Device']);
        $orgA = $this->makeClientOrganization('Filter Org A');
        $orgB = $this->makeClientOrganization('Filter Org B');
        $this->makeOrganizationSerial($product, $orgA, 'F-A1');
        $this->makeOrganizationSerial($product, $orgB, 'F-B1');

        $response = $this->getJson('/api/v1/dashboard/reports/customer-devices?organization_id='.$orgA->id);
        $response->assertOk();

        $rows = collect($response->json('data.data'));
        $this->assertSame(['F-A1'], $rows->pluck('serial_no')->all());
        $this->assertTrue($rows->every(fn ($r) => $r['customer']['id'] === $orgA->id));
    }

    public function test_customers_data_returns_branch_aggregate_shape(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson('/api/v1/dashboard/reports/customers-data');
        $response->assertOk();

        $rows = collect($response->json('data.data'));
        $branchRow = $rows->firstWhere('branch_id', $this->branch->id);

        $this->assertNotNull($branchRow);
        $this->assertSame(1, $branchRow['customers_count']);
        $this->assertArrayNotHasKey('customer_names', $branchRow);

        // The linked customer branch must never appear as a report row.
        $this->assertNull($rows->firstWhere('branch_id', $this->customerBranch->id));
    }

    public function test_customers_data_branch_export_rejects_non_vendor_branch(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->getJson(
            '/api/v1/dashboard/reports/customers-data/'.$this->customerBranch->id.'/export'
        );

        $response->assertStatus(422);
    }

    public function test_all_export_endpoints_return_excel_files(): void
    {
        Sanctum::actingAs($this->user);

        $exportEndpoints = array_map(fn (string $endpoint) => $endpoint.'/export', self::LIST_ENDPOINTS);
        $exportEndpoints[] = '/api/v1/dashboard/reports/customers-data/'.$this->branch->id.'/export';

        foreach ($exportEndpoints as $endpoint) {
            $response = $this->get($endpoint.'?from_date=2026-07-01&to_date=2026-07-31');
            $response->assertOk();
            $this->assertStringContainsString(
                'spreadsheetml',
                $response->headers->get('content-type', ''),
                "Export {$endpoint} did not return an Excel file"
            );
        }
    }

    public function test_ppm_export_preserves_all_material_details(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->get('/api/v1/dashboard/reports/ppm/export');
        $response->assertOk();

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $cells = collect($sheet->toArray())->flatten()->filter()->implode("\n");

        foreach (['BM-1001', 'MN-9001', 'Filter', 'qty: 2', 'BM-2002', 'MN-9002', 'Tubing', 'qty: 1'] as $expected) {
            $this->assertStringContainsString($expected, $cells);
        }
    }

    public function test_branch_customers_export_lists_linked_client_organizations(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->get('/api/v1/dashboard/reports/customers-data/'.$this->branch->id.'/export');
        $response->assertOk();

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $cells = collect($sheet->toArray())->flatten()->filter()->implode("\n");

        // The client organization owning the linked customer branch (the
        // "customer" shown on the dashboard Customers page).
        $this->assertStringContainsString('Alpha Lab', $cells);
    }

    public function test_customers_data_count_matches_organizations_endpoint(): void
    {
        Sanctum::actingAs($this->user);

        // Two more client organizations, each owning a branch linked to Aden.
        $orgB = $this->makeClientOrganization('Beta Lab');
        $orgC = $this->makeClientOrganization('Gamma Lab');
        $this->makeCustomerBranch($this->branch, $orgB, 'Beta HQ');
        $this->makeCustomerBranch($this->branch, $orgC, 'Gamma HQ');

        $orgEndpoint = $this->getJson(
            '/api/v1/dashboard/organizations?per_page=10&page=1&biolab_branch_id='.$this->branch->id
        );
        $orgEndpoint->assertOk();
        $orgTotal = $orgEndpoint->json('data.meta.total') ?? $orgEndpoint->json('meta.total');

        $report = $this->getJson('/api/v1/dashboard/reports/customers-data?branch_id='.$this->branch->id);
        $report->assertOk();
        $reportCount = collect($report->json('data.data'))
            ->firstWhere('branch_id', $this->branch->id)['customers_count'];

        $this->assertSame(3, $reportCount, 'Report must count the 3 linked client organizations');
        $this->assertSame($orgTotal, $reportCount, 'Report count must match the organizations endpoint total');
    }
}
