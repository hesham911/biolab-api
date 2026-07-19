<?php

namespace Tests\Feature\Reports;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Manufacturer;
use App\Models\Product;
use App\Models\ReceivedByOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Manufacturer Maintenance Summary & Details.
 *
 * Graph built in setUp() — one row per SUBMITTED report form:
 *   Roche   — 3 maintenance operations:
 *               A  2026-07-01  Cairo  [Warranty, PPM]
 *               B  2026-07-05  Cairo  [PPM]
 *               C  2026-08-10  Giza   [Full service, On call, service,
 *                                      Emergency call, Visit, Installation,
 *                                      Workshop]
 *   Siemens — 1 maintenance operation:
 *               D  2026-07-02  Cairo  [Visit]
 *   Philips — a ticket and a visit but NO submitted report form, so it must
 *             never appear on the report.
 */
class ManufacturerMaintenanceSummaryReportTest extends TestCase
{
    use BuildsReportGraph, RefreshDatabase;

    private const ENDPOINT = '/api/v1/dashboard/reports/manufacturer-maintenance-summary';

    /**
     * The nine dashboard options exactly as production stores them: five carry
     * a stable code, four carry none and must resolve by label. Option 1 keeps
     * the real "Warrany" label typo so the label fallback is tested honestly.
     *
     * @var array<string, array{code: ?string, label: string, en: string, ar: string}>
     */
    private const DASHBOARD_OPTIONS = [
        'warranty' => ['code' => null, 'label' => 'Warrany', 'en' => 'Warranty', 'ar' => 'ضمان'],
        'full_service' => ['code' => null, 'label' => 'Full service', 'en' => 'Full service', 'ar' => 'خدمة كاملة'],
        'on_call' => ['code' => 'on_call', 'label' => 'On call', 'en' => 'On call', 'ar' => 'تحت الطلب'],
        'service' => ['code' => null, 'label' => 'service', 'en' => 'service', 'ar' => 'خدمة'],
        'emergency_call' => ['code' => 'emergency_call', 'label' => 'Emergency call', 'en' => 'Emergency call', 'ar' => 'مكالمة طوارئ'],
        'visit' => ['code' => null, 'label' => 'Visit', 'en' => 'Visit', 'ar' => 'زيارة'],
        'installation' => ['code' => 'installation', 'label' => 'Installation', 'en' => 'Installation', 'ar' => 'تركيب'],
        'ppm' => ['code' => 'ppm', 'label' => 'PPM', 'en' => 'PPM', 'ar' => 'صيانة وقائية دورية'],
        'workshop' => ['code' => 'workshop', 'label' => 'Workshop', 'en' => 'Workshop', 'ar' => 'ورشة'],
    ];

    private User $user;

    private Engineer $engineer;

    private Customer $alpha;

    private Branch $cairo;

    private Branch $giza;

    private Manufacturer $roche;

    private Manufacturer $siemens;

    private Manufacturer $philips;

    /** @var array<string, int> option key => received_by_options.id */
    private array $optionIds = [];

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

        $this->seedDashboardOptions();

        $this->engineer = Engineer::factory()->create();
        $this->cairo = $this->makeBranch('Cairo');
        $this->giza = $this->makeBranch('Giza');
        $this->alpha = $this->makeCustomer('Alpha Lab');

        $rocheProduct = $this->makeProduct(['manufacturer' => 'Roche', 'device' => 'Analyzer X']);
        $siemensProduct = $this->makeProduct(['manufacturer' => 'Siemens', 'device' => 'Cobas 6000']);
        $philipsProduct = $this->makeProduct(['manufacturer' => 'Philips', 'device' => 'Centrifuge P']);

        $this->roche = $rocheProduct->manufacturer;
        $this->siemens = $siemensProduct->manufacturer;
        $this->philips = $philipsProduct->manufacturer;

        // Roche — three maintenance operations.
        $this->makeOperation($rocheProduct, 'R-1', $this->cairo, '2026-07-01 09:00:00', ['warranty', 'ppm']);
        $this->makeOperation($rocheProduct, 'R-2', $this->cairo, '2026-07-05 09:00:00', ['ppm']);
        $this->makeOperation($rocheProduct, 'R-3', $this->giza, '2026-08-10 09:00:00', [
            'full_service', 'on_call', 'service', 'emergency_call', 'visit', 'installation', 'workshop',
        ]);

        // Siemens — one maintenance operation.
        $this->makeOperation($siemensProduct, 'S-1', $this->cairo, '2026-07-02 09:00:00', ['visit']);

        // Philips — a visit with no submitted report form.
        $philipsSerial = $this->makeOrganizationSerial($philipsProduct, $this->alpha->organization, 'P-1');
        $philipsTicket = $this->makeTicket($this->alpha, $philipsSerial, $this->cairo);
        $this->makeVisit($philipsTicket, $this->engineer, '2026-07-03 09:00:00', '2026-07-03 10:00:00');

        Sanctum::actingAs($this->user);
    }

    private function seedDashboardOptions(): void
    {
        foreach (self::DASHBOARD_OPTIONS as $key => $spec) {
            $this->optionIds[$key] = ReceivedByOption::create([
                'label' => $spec['label'],
                'code' => $spec['code'],
                'options_en' => $spec['en'],
                'options_ar' => $spec['ar'],
                'is_active' => true,
            ])->id;
        }
    }

    /**
     * One maintenance operation: serial → ticket → visit → submitted report
     * form carrying the given received_by options.
     *
     * @param  list<string>  $optionKeys
     */
    private function makeOperation(
        Product $product,
        string $serialNumber,
        Branch $branch,
        string $startedAt,
        array $optionKeys,
        ?Customer $customer = null,
    ): void {
        $customer ??= $this->alpha;

        $serial = $this->makeOrganizationSerial($product, $customer->organization, $serialNumber);
        $ticket = $this->makeTicket($customer, $serial, $branch);
        $visit = $this->makeVisit($ticket, $this->engineer, $startedAt, null);

        $this->makeReportForm($visit, [
            'received_by' => array_map(fn (string $key) => $this->optionIds[$key], $optionKeys),
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, array<string, mixed>>
     */
    private function summaryRows(array $params = []): array
    {
        $response = $this->getJson(self::ENDPOINT.'?'.http_build_query($params));
        $response->assertOk();

        return $response->json('data.data');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    private function rowFor(array $rows, Manufacturer $manufacturer): ?array
    {
        foreach ($rows as $row) {
            if ((int) $row['manufacturer_id'] === $manufacturer->id) {
                return $row;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Summary — shape and grain
    // ------------------------------------------------------------------

    public function test_summary_opens_without_selecting_a_manufacturer(): void
    {
        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonStructure([
                'data' => ['data' => [[
                    'manufacturer_id', 'manufacturer_name', 'total_maintenance_count',
                    'warranty_count', 'full_service_count', 'on_call_count', 'service_count',
                    'emergency_call_count', 'visit_count', 'installation_count',
                    'ppm_count', 'workshop_count',
                ]]],
            ]);
    }

    public function test_returns_one_row_per_manufacturer(): void
    {
        $rows = $this->summaryRows();

        $ids = array_column($rows, 'manufacturer_id');

        $this->assertSame($ids, array_unique($ids), 'Each manufacturer must appear exactly once.');
        $this->assertEqualsCanonicalizing([$this->roche->id, $this->siemens->id], $ids);
    }

    public function test_total_counts_distinct_submitted_report_forms(): void
    {
        $rows = $this->summaryRows();

        $this->assertSame(3, $this->rowFor($rows, $this->roche)['total_maintenance_count']);
        $this->assertSame(1, $this->rowFor($rows, $this->siemens)['total_maintenance_count']);
    }

    public function test_manufacturer_without_maintenance_is_excluded(): void
    {
        $rows = $this->summaryRows();

        $this->assertNull(
            $this->rowFor($rows, $this->philips),
            'Philips has a visit but no submitted report form, so it has no maintenance operations.'
        );
    }

    // ------------------------------------------------------------------
    // Per-option counts — all nine dashboard options
    // ------------------------------------------------------------------

    /**
     * Covers all nine option columns, including the four whose
     * received_by_options row carries no stable code.
     */
    public function test_each_received_by_option_column_counts_its_own_option(): void
    {
        $roche = $this->rowFor($this->summaryRows(), $this->roche);

        $this->assertSame(1, $roche['warranty_count'], 'Warranty (uncoded, label "Warrany")');
        $this->assertSame(1, $roche['full_service_count'], 'Full service (uncoded)');
        $this->assertSame(1, $roche['on_call_count'], 'On call (code on_call)');
        $this->assertSame(1, $roche['service_count'], 'service (uncoded)');
        $this->assertSame(1, $roche['emergency_call_count'], 'Emergency call (code emergency_call)');
        $this->assertSame(1, $roche['visit_count'], 'Visit (uncoded)');
        $this->assertSame(1, $roche['installation_count'], 'Installation (code installation)');
        $this->assertSame(2, $roche['ppm_count'], 'PPM (code ppm) — forms A and B');
        $this->assertSame(1, $roche['workshop_count'], 'Workshop (code workshop)');
    }

    /**
     * "service" must not swallow "Full service": both are exact-label matches
     * on distinct rows, so each column counts only its own option.
     */
    public function test_service_and_full_service_are_distinct_columns(): void
    {
        $siemens = $this->rowFor($this->summaryRows(), $this->siemens);

        $this->assertSame(1, $siemens['visit_count']);
        $this->assertSame(0, $siemens['service_count']);
        $this->assertSame(0, $siemens['full_service_count']);
        $this->assertSame(0, $siemens['ppm_count']);
    }

    public function test_multi_option_report_counts_once_in_total_and_once_per_selected_option(): void
    {
        // Form A carries Warranty + PPM. Form B carries PPM alone.
        $roche = $this->rowFor($this->summaryRows(), $this->roche);

        $this->assertSame(3, $roche['total_maintenance_count']);
        $this->assertSame(1, $roche['warranty_count']);
        $this->assertSame(2, $roche['ppm_count']);

        // The option columns legitimately over-sum the total, because form C
        // alone contributes to seven of them.
        $optionSum = $roche['warranty_count'] + $roche['full_service_count'] + $roche['on_call_count']
            + $roche['service_count'] + $roche['emergency_call_count'] + $roche['visit_count']
            + $roche['installation_count'] + $roche['ppm_count'] + $roche['workshop_count'];

        $this->assertSame(10, $optionSum);
        $this->assertGreaterThan($roche['total_maintenance_count'], $optionSum);
    }

    // ------------------------------------------------------------------
    // Filters
    // ------------------------------------------------------------------

    public function test_date_filter_narrows_the_counts(): void
    {
        // August window keeps only Roche form C and drops Siemens entirely.
        $rows = $this->summaryRows(['from_date' => '2026-08-01', 'to_date' => '2026-08-31']);

        $this->assertCount(1, $rows);

        $roche = $this->rowFor($rows, $this->roche);
        $this->assertSame(1, $roche['total_maintenance_count']);
        $this->assertSame(0, $roche['ppm_count'], 'Both PPM forms fall in July.');
        $this->assertSame(0, $roche['warranty_count']);
        $this->assertSame(1, $roche['workshop_count']);
    }

    public function test_manufacturer_filter_returns_only_that_manufacturer(): void
    {
        $rows = $this->summaryRows(['manufacturer_id' => $this->siemens->id]);

        $this->assertCount(1, $rows);
        $this->assertSame($this->siemens->id, $rows[0]['manufacturer_id']);
        $this->assertSame(1, $rows[0]['total_maintenance_count']);
    }

    public function test_branch_filter_narrows_the_counts(): void
    {
        $roche = $this->rowFor($this->summaryRows(['branch_id' => $this->giza->id]), $this->roche);

        $this->assertSame(1, $roche['total_maintenance_count'], 'Only form C was serviced by Giza.');
        $this->assertSame(1, $roche['installation_count']);
        $this->assertSame(0, $roche['ppm_count']);
    }

    /**
     * This is an aggregated management report: only from_date, to_date,
     * manufacturer_id and branch_id may change what it returns. The
     * operation-level filters are not merely ignored by the query — they are
     * not accepted by the request at all.
     */
    public function test_only_the_four_management_filters_are_accepted(): void
    {
        $request = new \App\Http\Requests\V1\Dashboard\Reports\ManufacturerMaintenanceSummaryReportRequest;

        $this->assertEqualsCanonicalizing(
            ['from_date', 'to_date', 'manufacturer_id', 'branch_id', 'per_page'],
            array_keys($request->rules())
        );
    }

    /**
     * Operation-level params must not change a single count. Passing them all
     * at once has to return exactly the unfiltered report.
     */
    public function test_operation_level_filters_are_ignored_on_the_summary(): void
    {
        $baseline = $this->summaryRows();

        $withStrayParams = $this->summaryRows([
            'customer_id' => $this->alpha->organization_id,
            'organization_id' => $this->alpha->organization_id,
            'search' => 'Siemens',
            'serial_no' => 'R-1',
            'received_by_option' => 'ppm_count',
        ]);

        $this->assertSame($baseline, $withStrayParams);
    }

    // ------------------------------------------------------------------
    // Exports
    // ------------------------------------------------------------------

    /**
     * @return array<int, array<int, mixed>>
     */
    private function sheetRows(string $url): array
    {
        $response = $this->get($url);
        $response->assertOk();

        return IOFactory::load($response->baseResponse->getFile()->getPathname())
            ->getActiveSheet()
            ->toArray();
    }

    public function test_summary_export_matches_the_json_counts(): void
    {
        $rows = $this->sheetRows(self::ENDPOINT.'/export');

        $this->assertSame([
            'No.', 'Manufacturer', 'Total Maintenance', 'Warranty', 'Full service', 'On call',
            'service', 'Emergency call', 'Visit', 'Installation', 'PPM', 'Workshop',
        ], $rows[0]);

        $this->assertNotContains('Download Details', $rows[0]);

        $roche = collect($rows)->firstWhere(1, 'Roche');
        $json = $this->rowFor($this->summaryRows(), $this->roche);

        $this->assertSame($json['total_maintenance_count'], (int) $roche[2]);
        $this->assertSame($json['warranty_count'], (int) $roche[3]);
        $this->assertSame($json['full_service_count'], (int) $roche[4]);
        $this->assertSame($json['on_call_count'], (int) $roche[5]);
        $this->assertSame($json['service_count'], (int) $roche[6]);
        $this->assertSame($json['emergency_call_count'], (int) $roche[7]);
        $this->assertSame($json['visit_count'], (int) $roche[8]);
        $this->assertSame($json['installation_count'], (int) $roche[9]);
        $this->assertSame($json['ppm_count'], (int) $roche[10]);
        $this->assertSame($json['workshop_count'], (int) $roche[11]);
    }

    public function test_details_export_has_the_required_columns_and_values(): void
    {
        $rows = $this->sheetRows(self::ENDPOINT.'/'.$this->roche->id.'/details/export');

        $this->assertSame(
            ['Serial No', 'Customer', 'Engineer', 'Instrument / Device Name', 'Date', 'Received By Options'],
            $rows[0]
        );

        $formA = collect($rows)->firstWhere(0, 'R-1');

        $this->assertNotNull($formA);
        $this->assertSame($this->alpha->organization->name_en, $formA[1]);
        $this->assertSame($this->engineer->employee->name, $formA[2]);
        $this->assertSame('Analyzer X', $formA[3]);
        $this->assertSame('2026-07-01', $formA[4]);
    }

    public function test_details_export_row_count_equals_the_total_maintenance_count(): void
    {
        $rows = $this->sheetRows(self::ENDPOINT.'/'.$this->roche->id.'/details/export');
        $total = $this->rowFor($this->summaryRows(), $this->roche)['total_maintenance_count'];

        // Minus the heading row: one detail row per maintenance operation, so
        // a multi-option form never splits into several rows.
        $this->assertSame($total, count($rows) - 1);
    }

    public function test_details_export_lists_multiple_options_comma_separated(): void
    {
        $rows = $this->sheetRows(self::ENDPOINT.'/'.$this->roche->id.'/details/export');

        $formA = collect($rows)->firstWhere(0, 'R-1');
        $this->assertSame('Warranty, PPM', $formA[5]);

        $formB = collect($rows)->firstWhere(0, 'R-2');
        $this->assertSame('PPM', $formB[5]);
    }

    public function test_details_export_honours_the_page_filters(): void
    {
        $rows = $this->sheetRows(
            self::ENDPOINT.'/'.$this->roche->id.'/details/export?from_date=2026-08-01&to_date=2026-08-31'
        );

        $this->assertCount(2, $rows, 'Heading plus the single August operation.');
        $this->assertSame('R-3', $rows[1][0]);
    }

    /**
     * The per-option drill-down was removed: a received_by_option param must
     * not narrow the sheet, so all three Roche operations still come back.
     */
    public function test_details_export_does_not_apply_received_by_option(): void
    {
        $rows = $this->sheetRows(
            self::ENDPOINT.'/'.$this->roche->id.'/details/export?received_by_option=ppm_count'
        );

        $this->assertCount(4, $rows, 'Heading plus all three Roche operations, not just the PPM ones.');
        $this->assertEqualsCanonicalizing(
            ['R-1', 'R-2', 'R-3'],
            [$rows[1][0], $rows[2][0], $rows[3][0]]
        );
    }

    public function test_details_export_does_not_apply_serial_no(): void
    {
        $rows = $this->sheetRows(
            self::ENDPOINT.'/'.$this->roche->id.'/details/export?serial_no=R-1'
        );

        $this->assertCount(4, $rows, 'Heading plus all three Roche operations, not just R-1.');
    }

    public function test_details_export_does_not_apply_customer_or_organization(): void
    {
        $other = $this->makeCustomer('Beta Lab');

        $rows = $this->sheetRows(
            self::ENDPOINT.'/'.$this->roche->id.'/details/export'
            .'?customer_id='.$other->organization_id
            .'&organization_id='.$other->organization_id
        );

        // Scoping to a customer that owns none of these devices would empty the
        // sheet if the filter were still applied.
        $this->assertCount(4, $rows);
    }

    /**
     * The route manufacturer wins, so the button can never be redirected at
     * another manufacturer's data by a stray query param.
     */
    public function test_details_export_ignores_a_manufacturer_id_query_param(): void
    {
        $rows = $this->sheetRows(
            self::ENDPOINT.'/'.$this->siemens->id.'/details/export?manufacturer_id='.$this->roche->id
        );

        $this->assertCount(2, $rows);
        $this->assertSame('S-1', $rows[1][0]);
    }

    public function test_summary_export_respects_the_manufacturer_filter(): void
    {
        $rows = $this->sheetRows(self::ENDPOINT.'/export?manufacturer_id='.$this->siemens->id);

        $this->assertCount(2, $rows, 'Heading plus the single Siemens row.');
        $this->assertSame('Siemens', $rows[1][1]);
        $this->assertSame(1, (int) $rows[1][2]);
    }

    // ------------------------------------------------------------------
    // Null-manufacturer data — intentionally excluded old records
    // ------------------------------------------------------------------

    /**
     * Devices whose product carries no manufacturer are old data. They must
     * vanish from the report entirely rather than surface as an "Unknown
     * Manufacturer" bucket.
     */
    public function test_records_with_a_null_manufacturer_are_excluded(): void
    {
        $orphanProduct = $this->makeProduct(['manufacturer' => 'Orphan', 'device' => 'Legacy Unit']);
        $orphanProduct->update(['manufacturer_id' => null]);

        $this->makeOperation($orphanProduct, 'O-1', $this->cairo, '2026-07-04 09:00:00', ['ppm']);

        $rows = $this->summaryRows();

        // Still only Roche and Siemens: the orphan operation is not counted
        // anywhere, and no extra row appeared for it.
        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(
            [$this->roche->id, $this->siemens->id],
            array_column($rows, 'manufacturer_id')
        );
        $this->assertSame(3, $this->rowFor($rows, $this->roche)['total_maintenance_count']);
    }

    public function test_no_unknown_manufacturer_row_is_added(): void
    {
        $orphanProduct = $this->makeProduct(['manufacturer' => 'Orphan', 'device' => 'Legacy Unit']);
        $orphanProduct->update(['manufacturer_id' => null]);
        $this->makeOperation($orphanProduct, 'O-2', $this->cairo, '2026-07-04 09:00:00', ['warranty']);

        $names = array_column($this->summaryRows(), 'manufacturer_name');

        foreach ($names as $name) {
            $this->assertStringNotContainsStringIgnoringCase('unknown', $name);
            $this->assertNotSame('N/A', $name);
        }
    }

    // ------------------------------------------------------------------
    // Manufacturer filter options
    // ------------------------------------------------------------------

    public function test_manufacturer_filter_options_are_reachable_with_report_show(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('report-show');
        Sanctum::actingAs($viewer);

        $response = $this->getJson('/api/v1/dashboard/reports/filter-options/manufacturers');

        $response->assertOk()->assertJsonStructure(['data' => [['id', 'name']]]);

        $names = array_column($response->json('data'), 'name');
        $this->assertContains('Roche', $names);
        $this->assertContains('Siemens', $names);
    }

    // ------------------------------------------------------------------
    // Permissions
    // ------------------------------------------------------------------

    public function test_json_endpoint_requires_report_show(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('download-report');
        Sanctum::actingAs($user);

        $this->getJson(self::ENDPOINT)->assertForbidden();
    }

    public function test_exports_require_download_report(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('report-show');
        Sanctum::actingAs($user);

        $this->getJson(self::ENDPOINT)->assertOk();
        $this->getJson(self::ENDPOINT.'/export')->assertForbidden();
        $this->getJson(self::ENDPOINT.'/'.$this->roche->id.'/details/export')->assertForbidden();
    }
}
