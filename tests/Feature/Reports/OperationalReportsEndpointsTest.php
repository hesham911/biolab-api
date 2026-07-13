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

    private ProductSerial $serial;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['report-show', 'download-report'] as $permission) {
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

        $this->customer = $this->makeCustomer();
        $this->engineer = Engineer::factory()->create();
        $this->branch = $this->makeBranch(uniqid('Branch-'));
        $this->serial = $this->makeSerial($this->customer);
        $this->customer->branches()->attach($this->branch->id);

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

    public function test_branch_customers_export_includes_customer_details(): void
    {
        Sanctum::actingAs($this->user);

        $response = $this->get('/api/v1/dashboard/reports/customers-data/'.$this->branch->id.'/export');
        $response->assertOk();

        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $cells = collect($sheet->toArray())->flatten()->filter()->implode("\n");

        $this->assertStringContainsString('Alpha Lab Contact', $cells);
        $this->assertStringContainsString('Alpha Lab', $cells);
    }
}
