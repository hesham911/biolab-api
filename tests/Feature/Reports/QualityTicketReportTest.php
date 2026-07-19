<?php

namespace Tests\Feature\Reports;

use App\Enum\InstrumentWorkingStatusEnum;
use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Enum\VisitSourceEnum;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ReceivedByOption;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\PdfReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * The official Quality Management Service Report template
 * (reports.ticket-report-quality), selected via config('reports.ticket_template').
 *
 * Like TicketReportPdfSignaturesTest, the public disk is NOT faked — the
 * service writes through Storage::disk('public') and verifies via
 * storage_path(), so both must point at the same place. Artifacts are tracked
 * and deleted in tearDown.
 */
class QualityTicketReportTest extends TestCase
{
    use RefreshDatabase;

    private const QUALITY = 'reports.ticket-report-quality';

    private Ticket $ticket;

    private TicketVisit $visit;

    /** @var list<string> */
    private array $createdPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        $type = OrganizationType::create([
            'name_en' => 'Client', 'name_ar' => 'عميل', 'code' => 'client', 'is_active' => true,
        ]);
        $organization = Organization::create([
            'name_en' => 'Test Hospital', 'name_ar' => 'مستشفى', 'type_id' => $type->id, 'role' => 'client', 'is_active' => true,
        ]);
        $customer = Customer::create([
            'organization_id' => $organization->id, 'type' => 'owner', 'is_active' => true,
        ]);
        $engineer = Engineer::factory()->create();

        $this->ticket = Ticket::create([
            'customer_id' => $customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::ACCEPT,
            'assigned_engineer_id' => $engineer->id,
        ]);

        $this->visit = $this->ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
            'ended_at' => now(),
            'is_final' => true,
        ]);

        $this->visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'action' => 'Work completed',
            'received_by' => [],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['cust_sig_', 'eng_sig_'] as $prefix) {
            $this->createdPaths[] = storage_path('app/public/tmp/'.$prefix.$this->visit->id.'.jpg');
        }
        $this->createdPaths[] = storage_path("app/public/tmp/ticket_{$this->ticket->id}_visit_1.pdf");

        foreach ($this->createdPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        foreach ($this->visit->signatures()->with('media')->get() as $signature) {
            $signature->clearMediaCollection('signature');
        }

        parent::tearDown();
    }

    /**
     * Seed the production received_by option set (labels + codes as deployed).
     *
     * @return array<string, ReceivedByOption> keyed by label
     */
    private function seedReceivedByOptions(): array
    {
        $rows = [
            ['label' => 'Warrany', 'options_en' => 'Warranty', 'code' => null],
            ['label' => 'Full service', 'options_en' => 'Full service', 'code' => null],
            ['label' => 'On call', 'options_en' => 'On call', 'code' => 'on_call'],
            ['label' => 'service', 'options_en' => 'service', 'code' => null],
            ['label' => 'Emergency call', 'options_en' => 'Emergency call', 'code' => 'emergency_call'],
            ['label' => 'Visit', 'options_en' => 'Visit', 'code' => null],
            ['label' => 'Installation', 'options_en' => 'Installation', 'code' => 'installation'],
            ['label' => 'PPM', 'options_en' => 'PPM', 'code' => 'ppm'],
            ['label' => 'Workshop', 'options_en' => 'Workshop', 'code' => 'workshop'],
        ];

        $created = [];
        foreach ($rows as $row) {
            $created[$row['label']] = ReceivedByOption::create($row + ['options_ar' => $row['options_en'], 'is_active' => true]);
        }

        return $created;
    }

    private function addSignature(SignatureRoleEnum $role, ?int $rating = null): void
    {
        $signature = $this->visit->signatures()->create([
            'signed_by_role' => $role,
            'name' => $role === SignatureRoleEnum::ENGINEER ? 'Eng. Ahmed' : 'Lab Senior',
            'source' => 'engineer_app',
            'rating' => $rating,
            'signed_at' => now(),
        ]);

        $signature->addMedia(UploadedFile::fake()->image('sig.png', 300, 120))
            ->toMediaCollection('signature');
    }

    private function track(string $path): string
    {
        $this->createdPaths[] = $path;

        return $path;
    }

    /**
     * Run the real service against the quality template and capture the view
     * data it builds.
     *
     * @return array<string, mixed>
     */
    private function captureViewData(): array
    {
        config(['reports.ticket_template' => self::QUALITY]);

        $captured = [];
        View::creator(self::QUALITY, function ($view) use (&$captured) {
            $captured = $view->getData();
        });

        $this->track(app(PdfReportService::class)->generateTicketReport($this->ticket, $this->visit));

        foreach (['customerSigImage', 'engineerSigImage'] as $key) {
            if (! empty($captured[$key])) {
                $this->track($captured[$key]);
            }
        }

        return $captured;
    }

    private function renderQualityHtml(): string
    {
        return View::make(self::QUALITY, $this->captureViewData())->render();
    }

    private function generateQualityPdf(): string
    {
        config(['reports.ticket_template' => self::QUALITY]);

        return $this->track(app(PdfReportService::class)->generateTicketReport($this->ticket, $this->visit));
    }

    // ── Template selection ───────────────────────────────────────────────────

    public function test_old_template_is_used_by_default(): void
    {
        $this->assertSame('reports.ticket-report', config('reports.ticket_template'));

        $oldUsed = false;
        View::creator('reports.ticket-report', function () use (&$oldUsed) {
            $oldUsed = true;
        });

        $path = $this->track(app(PdfReportService::class)->generateTicketReport($this->ticket, $this->visit));

        $this->assertTrue($oldUsed, 'Default config must render the original template.');
        $this->assertStringStartsWith('%PDF', file_get_contents($path, false, null, 0, 4));
    }

    public function test_quality_template_renders_without_undefined_variables(): void
    {
        $html = $this->renderQualityHtml();

        $this->assertStringContainsString('SERVICE REPORT', $html);
        $this->assertStringContainsString('QUALITY MANAGEMENT SYSTEM', $html);
        $this->assertStringContainsString('QR-MD-05-02', $html);
    }

    public function test_quality_pdf_generates_and_is_one_page_for_normal_data(): void
    {
        $path = $this->generateQualityPdf();

        $content = file_get_contents($path);
        $this->assertStringStartsWith('%PDF', $content);

        preg_match_all('#/Type\s*/Page\b(?!s)#', $content, $matches);
        $this->assertCount(1, $matches[0], 'Normal data must produce a one-page PDF.');
    }

    // ── Signature combinations ───────────────────────────────────────────────

    public function test_quality_pdf_generates_for_all_signature_combinations(): void
    {
        // none
        $this->assertStringStartsWith('%PDF', file_get_contents($this->generateQualityPdf()));

        // customer only
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 5);
        $this->assertStringStartsWith('%PDF', file_get_contents($this->generateQualityPdf()));

        // both
        $this->addSignature(SignatureRoleEnum::ENGINEER);
        $html = $this->renderQualityHtml();
        $this->assertStringContainsString('alt="Engineer Signature"', $html);
        $this->assertStringContainsString('alt="Customer Signature"', $html);
    }

    public function test_quality_pdf_generates_with_engineer_signature_only(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER);

        $html = $this->renderQualityHtml();

        $this->assertStringContainsString('alt="Engineer Signature"', $html);
        $this->assertStringNotContainsString('alt="Customer Signature"', $html);
    }

    // ── Manufacturer area ────────────────────────────────────────────────────

    private function attachProductSerial(bool $withLogo): void
    {
        $manufacturer = Manufacturer::create(['name_en' => 'Roche Diagnostics', 'name_ar' => 'روش', 'is_active' => true]);

        if ($withLogo) {
            $manufacturer->addMedia(UploadedFile::fake()->image('logo.png', 400, 200))
                ->toMediaCollection('images');
        }

        $product = Product::create([
            'name_en' => 'Cobas e402', 'name_ar' => 'كوباس',
            'description_en' => 'd', 'description_ar' => 'd',
            'price' => 1, 'is_active' => true, 'manufacturer_id' => $manufacturer->id,
        ]);

        $serial = ProductSerial::create([
            'product_id' => $product->id,
            'serial_number' => 'SN-Q-001',
            'status' => 'available',
            'is_blocked' => false,
            'operating_date' => '2025-01-15',
        ]);

        $this->ticket->update(['product_serial_id' => $serial->id]);
        $this->ticket->refresh();
    }

    public function test_manufacturer_logo_renders_when_present(): void
    {
        $this->attachProductSerial(withLogo: true);

        $html = $this->renderQualityHtml();

        $this->assertStringContainsString('alt="Manufacturer"', $html);
        $this->assertStringContainsString('15/01/2025', $html, 'operating_date must render as Installation Date');
    }

    public function test_manufacturer_name_fallback_when_logo_missing(): void
    {
        $this->attachProductSerial(withLogo: false);

        $html = $this->renderQualityHtml();

        $this->assertStringNotContainsString('alt="Manufacturer"', $html);
        $this->assertStringContainsString('Roche Diagnostics', $html);
    }

    public function test_manufacturer_area_blank_when_neither_exists(): void
    {
        $html = $this->renderQualityHtml();

        $this->assertStringNotContainsString('alt="Manufacturer"', $html);
    }

    // ── Spare parts ──────────────────────────────────────────────────────────

    private function setMaterials(array $materials): void
    {
        $this->visit->reportForm()->update(['materials_used' => $materials ?: null]);
        $this->visit->refresh();
    }

    private function countSparePartRows(string $html): int
    {
        return substr_count($html, 'height:5.5mm');
    }

    public function test_spare_parts_zero_renders_three_empty_rows(): void
    {
        $this->assertSame(3, $this->countSparePartRows($this->renderQualityHtml()));
    }

    public function test_spare_parts_one_renders_value_plus_padding_rows(): void
    {
        $this->setMaterials([['part_no' => 'BM-1', 'manufacturing_no' => 'M-1', 'description' => 'Filter', 'qty' => 2]]);

        $html = $this->renderQualityHtml();

        $this->assertSame(3, $this->countSparePartRows($html));
        $this->assertStringContainsString('BM-1', $html);
        $this->assertStringContainsString('Filter', $html);
    }

    public function test_spare_parts_more_than_three_renders_all_rows(): void
    {
        $this->setMaterials(collect(range(1, 5))->map(fn ($i) => [
            'part_no' => "BM-{$i}", 'manufacturing_no' => null, 'description' => "Part {$i}", 'qty' => 1,
        ])->all());

        $html = $this->renderQualityHtml();

        $this->assertSame(5, $this->countSparePartRows($html));
        $this->assertStringContainsString('BM-5', $html);
    }

    // ── received_by → service-type checkboxes ────────────────────────────────

    public function test_selected_received_by_options_drive_checkboxes(): void
    {
        $options = $this->seedReceivedByOptions();
        $this->visit->reportForm()->update([
            'received_by' => [$options['Full service']->id, $options['Workshop']->id],
        ]);
        $this->visit->refresh();

        $types = $this->captureViewData()['serviceTypes'];

        $this->assertTrue($types['full_service']);
        $this->assertTrue($types['workshop']);
        $this->assertFalse($types['warranty']);
        $this->assertFalse($types['emergency_call']);
        $this->assertFalse($types['ppm']);
    }

    public function test_received_by_aliases_map_to_renamed_target_boxes(): void
    {
        $options = $this->seedReceivedByOptions();
        $this->visit->reportForm()->update([
            'received_by' => [$options['service']->id, $options['Visit']->id],
        ]);
        $this->visit->refresh();

        $types = $this->captureViewData()['serviceTypes'];

        $this->assertTrue($types['repair'], '"service" option must check the repair box');
        $this->assertTrue($types['visit_for_qua'], '"Visit" option must check the Visit for Qua. box');
        $this->assertFalse($types['full_service']);
    }

    public function test_no_received_by_selection_checks_nothing(): void
    {
        $this->seedReceivedByOptions();

        $types = $this->captureViewData()['serviceTypes'];

        $this->assertSame([], array_keys(array_filter($types)));
    }

    // ── Customer satisfaction mapping ────────────────────────────────────────

    /**
     * @return array<string, array{0: ?int, 1: ?string}>
     */
    public static function satisfactionCases(): array
    {
        return [
            'rating 5 → excellent' => [5, 'excellent'],
            'rating 4 → very good' => [4, 'very_good'],
            'rating 3 → good' => [3, 'good'],
            'rating 2 → not good' => [2, 'not_good'],
            'rating 1 → not good' => [1, 'not_good'],
            'no rating → none' => [null, null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('satisfactionCases')]
    public function test_satisfaction_mapping(?int $rating, ?string $expectedKey): void
    {
        if ($rating !== null) {
            $this->addSignature(SignatureRoleEnum::CUSTOMER, $rating);
        }

        $satisfaction = $this->captureViewData()['satisfaction'];

        $checked = array_keys(array_filter($satisfaction));
        $this->assertSame($expectedKey === null ? [] : [$expectedKey], $checked);
    }
}
