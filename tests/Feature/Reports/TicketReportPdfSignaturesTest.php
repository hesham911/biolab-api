<?php

namespace Tests\Feature\Reports;

use App\Enum\InstrumentWorkingStatusEnum;
use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Enum\VisitSourceEnum;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Engineer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\V1\PdfReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Exercises the REAL PdfReportService against every signature combination.
 *
 * The blade view is intercepted so assertions run against the view data the
 * service builds (which is what decides whether a signature is rendered),
 * while a second set of tests drives full mPDF output to prove generation
 * never fails on missing signatures.
 */
class TicketReportPdfSignaturesTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

    /** @var list<string> */
    private array $createdPaths = [];

    /**
     * The public disk is intentionally NOT faked here: generateTicketReport()
     * writes through Storage::disk('public') but verifies via storage_path(),
     * so the two must point at the same place. Artifacts are tracked and
     * removed in tearDown instead.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $type = OrganizationType::create([
            'name_en' => 'Client', 'name_ar' => 'عميل', 'code' => 'client', 'is_active' => true,
        ]);
        $organization = Organization::create([
            'name_en' => 'Org', 'name_ar' => 'شركة', 'type_id' => $type->id, 'role' => 'client', 'is_active' => true,
        ]);
        $customer = Customer::create([
            'organization_id' => $organization->id, 'type' => 'owner', 'is_active' => true,
        ]);
        $engineer = Engineer::factory()->create(['is_active' => true]);
        $this->engineer = $engineer;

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
        // The service writes signature scratch images to deterministic paths;
        // remove them regardless of which entry point produced them.
        foreach (['cust_sig_', 'eng_sig_'] as $prefix) {
            $this->createdPaths[] = storage_path('app/public/tmp/'.$prefix.$this->visit->id.'.jpg');
        }

        foreach ($this->createdPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        // Media written by this test's signatures.
        foreach ($this->visit->signatures()->with('media')->get() as $signature) {
            $signature->clearMediaCollection('signature');
        }

        parent::tearDown();
    }

    private function track(string $path): string
    {
        $this->createdPaths[] = $path;

        return $path;
    }

    private function addSignature(SignatureRoleEnum $role, string $name): void
    {
        $signature = $this->visit->signatures()->create([
            'signed_by_role' => $role,
            'name' => $name,
            'source' => $role === SignatureRoleEnum::ENGINEER ? 'engineer_app' : 'client_app',
            'rating' => $role === SignatureRoleEnum::CUSTOMER ? 5 : null,
            'signed_at' => now(),
        ]);

        $signature->addMedia(UploadedFile::fake()->image('sig.png', 300, 120))
            ->toMediaCollection('signature');
    }

    /**
     * Capture the data the service passes to the report view without paying
     * for a full mPDF render.
     *
     * @return array<string, mixed>
     */
    private function captureViewData(): array
    {
        $captured = [];

        View::creator('reports.ticket-report', function ($view) use (&$captured) {
            $captured = $view->getData();

            // Temp signature images are cleaned up once the render finishes, so
            // record their existence here, while the render is still in flight.
            foreach (['customerSigImage', 'engineerSigImage'] as $key) {
                $captured[$key.'Existed'] = ! empty($captured[$key]) && file_exists($captured[$key]);
            }
        });

        $this->track(app(PdfReportService::class)->generateTicketReport($this->ticket, $this->visit));

        foreach (['customerSigImage', 'engineerSigImage'] as $key) {
            if (! empty($captured[$key])) {
                $this->track($captured[$key]);
            }
        }

        return $captured;
    }

    // ── View data: which signature images reach the template ─────────────────

    public function test_no_signatures_passes_null_for_both_images(): void
    {
        $data = $this->captureViewData();

        $this->assertNull($data['customerSigImage']);
        $this->assertNull($data['engineerSigImage']);
    }

    public function test_only_customer_signature_passes_customer_image(): void
    {
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        $data = $this->captureViewData();

        $this->assertNotNull($data['customerSigImage']);
        $this->assertTrue($data['customerSigImageExisted']);
        $this->assertNull($data['engineerSigImage']);
        $this->assertSame('Lab Senior', $data['customerData']['name']);
    }

    public function test_only_engineer_signature_passes_engineer_image(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $data = $this->captureViewData();

        $this->assertNotNull($data['engineerSigImage']);
        $this->assertTrue($data['engineerSigImageExisted']);
        $this->assertNull($data['customerSigImage']);
        $this->assertSame('Eng. Ahmed', $data['engineerData']['name']);
    }

    public function test_both_signatures_pass_two_distinct_images(): void
    {
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $data = $this->captureViewData();

        $this->assertNotNull($data['customerSigImage']);
        $this->assertNotNull($data['engineerSigImage']);
        $this->assertNotSame($data['customerSigImage'], $data['engineerSigImage']);
        $this->assertTrue($data['customerSigImageExisted']);
        $this->assertTrue($data['engineerSigImageExisted']);
    }

    public function test_missing_signature_file_on_disk_does_not_break_generation(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        // Simulate a signature row whose media file was lost.
        $media = $this->visit->fresh()->getEngineerSignature()->getFirstMedia('signature');
        @unlink($media->getPath());

        $data = $this->captureViewData();

        $this->assertNull($data['engineerSigImage']);
    }

    // ── Blade output: the images are actually emitted ────────────────────────

    private function renderReportHtml(): string
    {
        return View::make('reports.ticket-report', $this->captureViewData())->render();
    }

    public function test_blade_renders_both_signature_images_when_present(): void
    {
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $html = $this->renderReportHtml();

        $this->assertStringContainsString('alt="Customer Signature"', $html);
        $this->assertStringContainsString('alt="Engineer Signature"', $html);
        $this->assertStringContainsString('Eng. Ahmed', $html);
        $this->assertStringContainsString('Lab Senior', $html);
    }

    public function test_blade_omits_signature_images_when_absent(): void
    {
        $html = $this->renderReportHtml();

        $this->assertStringNotContainsString('alt="Customer Signature"', $html);
        $this->assertStringNotContainsString('alt="Engineer Signature"', $html);

        // The signature block itself still renders.
        $this->assertStringContainsString('SERVICE ENGINEER', $html);
    }

    public function test_blade_renders_only_engineer_image_when_customer_absent(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $html = $this->renderReportHtml();

        $this->assertStringContainsString('alt="Engineer Signature"', $html);
        $this->assertStringNotContainsString('alt="Customer Signature"', $html);
    }

    // ── End-to-end: combined submission produces a two-signature PDF ─────────

    public function test_combined_endpoint_produces_pdf_with_both_signatures(): void
    {
        $employee = Employee::create([
            'name' => 'Test Engineer',
            'username' => 'pdf_sig_eng',
            'email' => 'pdf_sig_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $this->engineer->id,
            'is_active' => true,
        ]);
        Sanctum::actingAs($employee, ['engineer']);

        // The real state machine only accepts a signature once the report has
        // been submitted, which is the state the mobile app signs from.
        $this->ticket->update([
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'report_submitted_at' => now(),
        ]);

        $this->track(storage_path("app/public/tmp/ticket_{$this->ticket->id}_visit_{$this->visit->visit_no}.pdf"));

        $this->postJson(
            "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature",
            [
                'customer_name' => 'Lab Senior',
                'customer_signature' => UploadedFile::fake()->image('cust.png', 300, 120),
                'engineer_name' => 'Eng. Ahmed',
                'engineer_signature' => UploadedFile::fake()->image('eng.png', 300, 120),
                'rating' => 5,
            ]
        )->assertStatus(200);

        // Both rows landed and the real PDF was regenerated once with both.
        $visit = $this->visit->fresh();
        $this->assertNotNull($visit->getInstrumentUserSignature());
        $this->assertNotNull($visit->getEngineerSignature());

        $pdf = $visit->getFirstMedia('report_pdf');
        $this->assertNotNull($pdf, 'A report PDF should have been generated.');
        $this->assertFileExists($pdf->getPath());

        // The view data the regenerated PDF was built from carries both images.
        $data = $this->captureViewData();
        $this->assertNotNull($data['customerSigImage']);
        $this->assertNotNull($data['engineerSigImage']);
    }

    // ── Full render: generation must succeed in every combination ────────────

    /**
     * @return array<string, array{0: list<SignatureRoleEnum>}>
     */
    public static function signatureCombinations(): array
    {
        return [
            'no signatures' => [[]],
            'customer only' => [[SignatureRoleEnum::CUSTOMER]],
            'engineer only' => [[SignatureRoleEnum::ENGINEER]],
            'both signatures' => [[SignatureRoleEnum::CUSTOMER, SignatureRoleEnum::ENGINEER]],
        ];
    }

    /**
     * @param  list<SignatureRoleEnum>  $roles
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('signatureCombinations')]
    public function test_pdf_generates_for_signature_combination(array $roles): void
    {
        foreach ($roles as $role) {
            $this->addSignature($role, $role === SignatureRoleEnum::ENGINEER ? 'Eng. Ahmed' : 'Lab Senior');
        }

        $path = $this->track(app(PdfReportService::class)->generateTicketReport($this->ticket, $this->visit));

        $this->assertFileExists($path);
        $this->assertStringStartsWith('%PDF', file_get_contents($path, false, null, 0, 4));
    }
}
