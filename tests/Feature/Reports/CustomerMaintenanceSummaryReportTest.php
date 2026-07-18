<?php

namespace Tests\Feature\Reports;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Organization;
use App\Models\ProductSerial;
use App\Models\User;
use App\Services\V1\Reports\CustomerMaintenanceSummaryReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Customer Maintenance Summary & Details.
 *
 * Graph built in setUp():
 *   Alpha  — 2 devices, 1 visit with 2 materials + 1 visit with none.
 *            Linked to BioLab branch Cairo.
 *   Beta   — 1 device, no maintenance. Linked to BioLab branches Cairo + Giza.
 *   Gamma  — 0 devices, no maintenance. No BioLab branch link.
 */
class CustomerMaintenanceSummaryReportTest extends TestCase
{
    use BuildsReportGraph, RefreshDatabase;

    private const ENDPOINT = '/api/v1/dashboard/reports/customer-maintenance-overview';

    private User $user;

    private Customer $alpha;

    private Customer $beta;

    private Organization $gamma;

    private Engineer $engineer;

    private Branch $cairo;

    private Branch $giza;

    private ProductSerial $alphaDeviceA;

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

        $this->engineer = Engineer::factory()->create();
        $this->cairo = $this->makeBranch('Cairo');
        $this->giza = $this->makeBranch('Giza');

        // Alpha — 2 devices, maintenance on one of them.
        $this->alpha = $this->makeCustomer('Alpha Lab');
        $this->makeCustomerBranch($this->cairo, $this->alpha->organization, 'Alpha HQ');
        $this->alphaDeviceA = $this->makeSerial($this->alpha, 'A-1');
        $this->makeSerial($this->alpha, 'A-2');

        $ticket = $this->makeTicket($this->alpha, $this->alphaDeviceA, $this->cairo);
        $visit1 = $this->makeVisit($ticket, $this->engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');
        $this->makeReportForm($visit1, [
            'materials_used' => [
                ['part_no' => 'P-001', 'manufacturing_no' => 'M-001', 'description' => 'Filter', 'qty' => 2],
                ['part_no' => 'P-002', 'manufacturing_no' => 'M-002', 'description' => 'Tube', 'qty' => 1],
            ],
        ]);
        $visit2 = $this->makeVisit($ticket, $this->engineer, '2026-08-15 09:00:00', '2026-08-15 10:00:00', 2);
        $this->makeReportForm($visit2, ['materials_used' => []]);

        // Beta — 1 device, no maintenance, linked to two BioLab branches.
        $this->beta = $this->makeCustomer('Beta Lab');
        $this->makeCustomerBranch($this->cairo, $this->beta->organization, 'Beta Cairo');
        $this->makeCustomerBranch($this->giza, $this->beta->organization, 'Beta Giza');
        $this->makeSerial($this->beta, 'B-1');

        // Gamma — no devices, no branch link.
        $this->gamma = $this->makeClientOrganization('Gamma Lab');

        Sanctum::actingAs($this->user);
    }

    // ------------------------------------------------------------------
    // Summary
    // ------------------------------------------------------------------

    public function test_the_summary_loads_all_customers_without_selecting_one(): void
    {
        $response = $this->getJson(self::ENDPOINT)->assertOk();

        $ids = collect($response->json('data.data'))->pluck('customer.id');

        $this->assertTrue($ids->contains($this->alpha->organization_id));
        $this->assertTrue($ids->contains($this->beta->organization_id));
        $this->assertTrue($ids->contains($this->gamma->id));
    }

    public function test_a_summary_row_carries_every_required_field(): void
    {
        $row = $this->summaryRowFor($this->alpha->organization_id);

        $this->assertSame([
            'no', 'customer', 'biolab_branch', 'devices_count',
            'maintenance_count', 'last_maintenance_date', 'warranty_status',
        ], array_keys($row));

        $this->assertSame($this->alpha->organization_id, $row['customer']['id']);
        $this->assertSame('Alpha Lab', $row['customer']['name']);
        $this->assertSame('Cairo', $row['biolab_branch']);
    }

    public function test_devices_count_counts_owned_product_serials(): void
    {
        $this->assertSame(2, $this->summaryRowFor($this->alpha->organization_id)['devices_count']);
        $this->assertSame(1, $this->summaryRowFor($this->beta->organization_id)['devices_count']);
        $this->assertSame(0, $this->summaryRowFor($this->gamma->id)['devices_count']);
    }

    public function test_maintenance_count_counts_visits_not_material_rows(): void
    {
        // Alpha has 2 visits; the first consumed 2 materials. Counting
        // materials would wrongly yield 3.
        $this->assertSame(2, $this->summaryRowFor($this->alpha->organization_id)['maintenance_count']);
    }

    public function test_last_maintenance_date_uses_the_latest_visit(): void
    {
        $this->assertSame(
            '2026-08-15',
            $this->summaryRowFor($this->alpha->organization_id)['last_maintenance_date']
        );
    }

    public function test_a_customer_with_no_maintenance_shows_zero_and_na(): void
    {
        $row = $this->summaryRowFor($this->beta->organization_id);

        $this->assertSame(0, $row['maintenance_count']);
        $this->assertSame('N/A', $row['last_maintenance_date']);
        $this->assertSame(1, $row['devices_count']);
    }

    public function test_the_date_filter_changes_aggregates_but_never_drops_customers(): void
    {
        $params = ['from_date' => '2026-07-01', 'to_date' => '2026-07-31'];

        $alpha = $this->summaryRowFor($this->alpha->organization_id, $params);
        $this->assertSame(1, $alpha['maintenance_count'], 'Only the July visit is in range');
        $this->assertSame('2026-07-01', $alpha['last_maintenance_date']);
        $this->assertSame(2, $alpha['devices_count'], 'Devices count ignores the date filter');

        // Customers with zero in-range maintenance still appear.
        $beta = $this->summaryRowFor($this->beta->organization_id, $params);
        $this->assertSame(0, $beta['maintenance_count']);
        $this->assertSame('N/A', $beta['last_maintenance_date']);
        $this->assertSame(1, $beta['devices_count']);
    }

    public function test_the_branch_filter_returns_only_customers_linked_to_that_biolab_branch(): void
    {
        $ids = collect($this->summaryRows(['branch_id' => $this->giza->id]))->pluck('customer.id');

        $this->assertTrue($ids->contains($this->beta->organization_id));
        $this->assertFalse($ids->contains($this->alpha->organization_id), 'Alpha is only linked to Cairo');
        $this->assertFalse($ids->contains($this->gamma->id), 'Gamma has no branch link');
    }

    public function test_a_customer_linked_to_several_branches_matches_any_of_them(): void
    {
        foreach ([$this->cairo, $this->giza] as $branch) {
            $ids = collect($this->summaryRows(['branch_id' => $branch->id]))->pluck('customer.id');

            $this->assertTrue(
                $ids->contains($this->beta->organization_id),
                "Beta must appear for branch {$branch->id}"
            );
        }
    }

    public function test_the_biolab_branch_column_lists_every_linked_branch(): void
    {
        $unfiltered = $this->summaryRowFor($this->beta->organization_id)['biolab_branch'];
        $this->assertSame('Cairo, Giza', $unfiltered);

        // With a branch selected, showing just the matching branch is allowed.
        $filtered = $this->summaryRowFor($this->beta->organization_id, ['branch_id' => $this->giza->id]);
        $this->assertSame('Giza', $filtered['biolab_branch']);

        $this->assertSame('N/A', $this->summaryRowFor($this->gamma->id)['biolab_branch']);
    }

    public function test_the_search_and_customer_filters_narrow_the_list(): void
    {
        $searched = collect($this->summaryRows(['search' => 'Beta']))->pluck('customer.id');
        $this->assertSame([$this->beta->organization_id], $searched->all());

        $byCustomer = collect($this->summaryRows(['customer_id' => $this->alpha->organization_id]));
        $this->assertCount(1, $byCustomer);
        $this->assertSame($this->alpha->organization_id, $byCustomer->first()['customer']['id']);
    }

    public function test_customer_id_is_an_organization_id_not_a_customers_id(): void
    {
        $unknown = Organization::max('id') + 500;

        $this->getJson(self::ENDPOINT.'?customer_id='.$unknown)
            ->assertStatus(422)
            ->assertJsonValidationErrors('customer_id');
    }

    public function test_warranty_status_reflects_the_product_serial_warranty_dates(): void
    {
        // No warranty dates anywhere yet.
        $this->assertSame('N/A', $this->summaryRowFor($this->alpha->organization_id)['warranty_status']);

        $this->alphaDeviceA->update(['warranty_end_at' => now()->addYear()]);
        $this->assertSame('All In Warranty', $this->summaryRowFor($this->alpha->organization_id)['warranty_status']);

        $second = ProductSerial::where('serial_number', 'A-2')->first();
        $second->update(['warranty_end_at' => now()->subYear()]);
        $this->assertSame('Partially In Warranty', $this->summaryRowFor($this->alpha->organization_id)['warranty_status']);

        $this->alphaDeviceA->update(['warranty_end_at' => now()->subMonth()]);
        $this->assertSame('Out Of Warranty', $this->summaryRowFor($this->alpha->organization_id)['warranty_status']);
    }

    public function test_the_warranty_status_filter_narrows_the_list(): void
    {
        $this->alphaDeviceA->update(['warranty_end_at' => now()->addYear()]);
        ProductSerial::where('serial_number', 'A-2')->first()->update(['warranty_end_at' => now()->addYear()]);

        $ids = collect($this->summaryRows(['warranty_status' => 'All In Warranty']))->pluck('customer.id');

        $this->assertSame([$this->alpha->organization_id], $ids->all());
    }

    public function test_the_summary_export_row_count_matches_the_json(): void
    {
        $total = $this->getJson(self::ENDPOINT.'?per_page=1')->assertOk()->json('data.total');

        $sheet = $this->sheetFrom(self::ENDPOINT.'/export');
        $dataRows = collect($sheet->toArray())->slice(1)->filter(fn ($r) => ! empty(array_filter($r)));

        $this->assertSame($total, $dataRows->count());
    }

    public function test_the_summary_export_headers_have_no_download_details_column(): void
    {
        $sheet = $this->sheetFrom(self::ENDPOINT.'/export');
        $headers = $sheet->toArray()[0];

        $this->assertSame(CustomerMaintenanceSummaryReportService::headings(), $headers);
        $this->assertNotContains('Download Details', $headers);
    }

    public function test_the_summary_export_applies_the_branch_filter(): void
    {
        $sheet = $this->sheetFrom(self::ENDPOINT.'/export?branch_id='.$this->giza->id);
        $dataRows = collect($sheet->toArray())->slice(1)->filter(fn ($r) => ! empty(array_filter($r)))->values();

        $this->assertCount(1, $dataRows);
        $this->assertSame('Beta Lab', $dataRows[0][1]);
    }

    // ------------------------------------------------------------------
    // Details
    // ------------------------------------------------------------------

    public function test_details_include_all_devices_when_no_date_filter_is_applied(): void
    {
        $rows = $this->detailRows($this->alpha->organization_id);

        // A-1: 2 material rows + 1 no-material row. A-2: 1 no-maintenance row.
        $this->assertCount(4, $rows);
        $this->assertSame(['A-1', 'A-1', 'A-1', 'A-2'], array_column($rows, 'serial_no'));
    }

    public function test_details_emit_one_row_per_material(): void
    {
        $rows = collect($this->detailRows($this->alpha->organization_id))
            ->where('maintenance_date', '2026-07-01');

        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(['P-001', 'P-002'], $rows->pluck('part_no')->all());
    }

    public function test_details_emit_one_row_for_a_visit_with_no_materials(): void
    {
        $row = collect($this->detailRows($this->alpha->organization_id))
            ->firstWhere('maintenance_date', '2026-08-15');

        $this->assertSame('N/A', $row['part_no']);
        $this->assertSame('N/A', $row['mat_no']);
        $this->assertSame('N/A', $row['number_of_parts']);
    }

    public function test_details_emit_one_row_for_a_device_with_no_maintenance(): void
    {
        $row = collect($this->detailRows($this->alpha->organization_id))->firstWhere('serial_no', 'A-2');

        $this->assertSame('No maintenance found', $row['description']);
        $this->assertSame('N/A', $row['maintenance_date']);
        $this->assertSame('N/A', $row['visit_id']);
    }

    public function test_details_drop_no_maintenance_placeholders_when_a_date_filter_is_applied(): void
    {
        $rows = $this->detailRows($this->alpha->organization_id, [
            'from_date' => '2026-07-01',
            'to_date' => '2026-07-31',
        ]);

        $this->assertCount(2, $rows, 'Only the July visit rows survive');
        $this->assertNotContains('A-2', array_column($rows, 'serial_no'));
        $this->assertSame(['2026-07-01', '2026-07-01'], array_column($rows, 'maintenance_date'));
    }

    public function test_the_details_branch_filter_scopes_to_the_selected_biolab_branch(): void
    {
        // Alpha's only maintenance was assigned to Cairo.
        $cairoRows = $this->detailRows($this->alpha->organization_id, [
            'branch_id' => $this->cairo->id,
            'from_date' => '2026-01-01',
            'to_date' => '2026-12-31',
        ]);
        $this->assertCount(3, $cairoRows);

        $gizaRows = $this->detailRows($this->alpha->organization_id, [
            'branch_id' => $this->giza->id,
            'from_date' => '2026-01-01',
            'to_date' => '2026-12-31',
        ]);
        $this->assertCount(0, $gizaRows, 'No maintenance was handled by Giza');
    }

    public function test_the_details_maintenance_date_falls_back_to_the_report_form_created_at(): void
    {
        $ticket = $this->makeTicket($this->beta, ProductSerial::where('serial_number', 'B-1')->first(), $this->cairo);
        $visit = $this->makeVisit($ticket, $this->engineer, null, null);
        $form = $this->makeReportForm($visit, ['materials_used' => []]);
        $form->forceFill(['created_at' => '2026-06-15 08:00:00'])->save();

        $row = collect($this->detailRows($this->beta->organization_id))->firstWhere('serial_no', 'B-1');
        $this->assertSame('2026-06-15', $row['maintenance_date']);

        // The fallback date is also what the range filter matches on.
        $this->assertCount(1, $this->detailRows($this->beta->organization_id, [
            'from_date' => '2026-06-01',
            'to_date' => '2026-06-30',
        ]));
    }

    public function test_details_say_no_spare_parts_used_when_the_form_has_no_action(): void
    {
        $ticket = $this->makeTicket($this->beta, ProductSerial::where('serial_number', 'B-1')->first(), $this->cairo);
        $visit = $this->makeVisit($ticket, $this->engineer, '2026-09-01 09:00:00', '2026-09-01 10:00:00');
        $this->makeReportForm($visit, ['materials_used' => [], 'action' => null]);

        $row = collect($this->detailRows($this->beta->organization_id))
            ->firstWhere('maintenance_date', '2026-09-01');

        $this->assertSame('No spare parts used', $row['description']);
        $this->assertSame('N/A', $row['part_no']);
    }

    public function test_the_details_product_and_serial_filters_work(): void
    {
        $deviceB = ProductSerial::where('serial_number', 'A-2')->first();

        $byProduct = $this->detailRows($this->alpha->organization_id, ['product_id' => $deviceB->product_id]);
        $this->assertSame(['A-2'], array_unique(array_column($byProduct, 'serial_no')));

        $bySerialId = $this->detailRows($this->alpha->organization_id, ['product_serial_id' => $this->alphaDeviceA->id]);
        $this->assertSame(['A-1'], array_unique(array_column($bySerialId, 'serial_no')));
        $this->assertCount(3, $bySerialId);

        $bySerialNo = $this->detailRows($this->alpha->organization_id, ['serial_no' => 'A-2']);
        $this->assertSame(['A-2'], array_unique(array_column($bySerialNo, 'serial_no')));
    }

    public function test_details_never_include_another_customers_devices(): void
    {
        $serials = array_column($this->detailRows($this->alpha->organization_id), 'serial_no');

        $this->assertNotContains('B-1', $serials);
    }

    public function test_the_details_export_uses_the_spare_parts_sheet_shape(): void
    {
        $sheet = $this->sheetFrom(self::ENDPOINT.'/'.$this->alpha->organization_id.'/details/export');

        $this->assertSame('Customer Maintenance & Spare Parts Report', $sheet->getCell('A1')->getValue());
        $this->assertSame('Customer:', $sheet->getCell('A2')->getValue());
        $this->assertSame('Alpha Lab', $sheet->getCell('B2')->getValue());
        $this->assertSame('Report Period:', $sheet->getCell('A3')->getValue());
        $this->assertSame('Generated At:', $sheet->getCell('A4')->getValue());

        $this->assertSame([
            'No.', 'Window: Start - End', 'Customer', 'Manf.', 'Instrument Model',
            'Instrument / Device', 'Serial No.', 'Maintenance Date', 'Ticket No.',
            'Visit ID', 'Engineer', 'Branch', 'DESCRIPTION', 'Part No.', 'Mat. No',
            'Number of Parts', 'Warranty',
        ], $sheet->rangeToArray('A6:Q6', null, true, false)[0]);
    }

    public function test_the_details_export_adds_a_branch_row_when_the_branch_filter_is_applied(): void
    {
        $sheet = $this->sheetFrom(
            self::ENDPOINT.'/'.$this->alpha->organization_id.'/details/export?branch_id='.$this->cairo->id
        );

        // The Branch row pushes Generated At and the header row down by one.
        $this->assertSame('Branch:', $sheet->getCell('A4')->getValue());
        $this->assertSame('Cairo', $sheet->getCell('B4')->getValue());
        $this->assertSame('Generated At:', $sheet->getCell('A5')->getValue());
        $this->assertSame('No.', $sheet->getCell('A7')->getValue());
    }

    public function test_the_details_export_row_count_matches_the_details_json(): void
    {
        $total = $this->getJson(self::ENDPOINT.'/'.$this->alpha->organization_id.'/details')
            ->assertOk()->json('data.total');

        $sheet = $this->sheetFrom(self::ENDPOINT.'/'.$this->alpha->organization_id.'/details/export');

        $this->assertSame($total, $sheet->getHighestRow() - 6);
    }

    public function test_the_details_export_ignores_a_customer_id_query_param(): void
    {
        // The route organization is authoritative; a stray customer_id must
        // never redirect the export at a different customer.
        $sheet = $this->sheetFrom(
            self::ENDPOINT.'/'.$this->alpha->organization_id.'/details/export?customer_id='.$this->beta->organization_id
        );

        $this->assertSame('Alpha Lab', $sheet->getCell('B2')->getValue());
    }

    // ------------------------------------------------------------------
    // Permissions
    // ------------------------------------------------------------------

    public function test_a_user_without_report_show_cannot_read_the_summary(): void
    {
        Sanctum::actingAs(User::factory()->create(['is_active' => true]));

        $this->getJson(self::ENDPOINT)->assertStatus(403);
        $this->getJson(self::ENDPOINT.'/'.$this->alpha->organization_id.'/details')->assertStatus(403);
    }

    public function test_a_user_without_download_report_cannot_export(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('report-show');
        Sanctum::actingAs($viewer);

        $this->getJson(self::ENDPOINT)->assertOk();
        $this->getJson(self::ENDPOINT.'/export')->assertStatus(403);
        $this->getJson(self::ENDPOINT.'/'.$this->alpha->organization_id.'/details/export')->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, array<string, mixed>>
     */
    private function summaryRows(array $params = []): array
    {
        return $this->getJson(self::ENDPOINT.'?'.http_build_query(array_merge(['per_page' => 100], $params)))
            ->assertOk()
            ->json('data.data');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function summaryRowFor(int $organizationId, array $params = []): array
    {
        $row = collect($this->summaryRows($params))->firstWhere('customer.id', $organizationId);

        $this->assertNotNull($row, "Expected a summary row for organization {$organizationId}");

        return $row;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, array<string, mixed>>
     */
    private function detailRows(int $organizationId, array $params = []): array
    {
        $query = http_build_query(array_merge(['per_page' => 500], $params));

        return $this->getJson(self::ENDPOINT.'/'.$organizationId.'/details?'.$query)
            ->assertOk()
            ->json('data.data');
    }

    private function sheetFrom(string $url): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $response = $this->get($url);
        $response->assertOk();

        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }
}
