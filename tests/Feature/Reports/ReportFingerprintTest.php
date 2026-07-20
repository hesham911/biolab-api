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
use App\Models\TicketReportSignature;
use App\Models\TicketVisit;
use App\Services\V1\PdfReportService;
use App\Services\V1\TicketReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Deterministic report-fingerprint staleness: staleness is decided by a
 * SHA-256 fingerprint of the rendered data stored in the media custom
 * properties, not by timestamps (which collide at second precision).
 */
class ReportFingerprintTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $type = OrganizationType::firstOrCreate(
            ['code' => 'client'],
            ['name_en' => 'Client', 'name_ar' => 'عميل', 'is_active' => true]
        );
        $organization = Organization::create([
            'name_en' => 'Org', 'name_ar' => 'شركة',
            'type_id' => $type->id, 'role' => 'client', 'is_active' => true,
        ]);
        $customer = Customer::create([
            'organization_id' => $organization->id, 'type' => 'owner', 'is_active' => true,
        ]);

        $this->engineer = Engineer::factory()->create(['is_active' => true]);

        $this->ticket = Ticket::create([
            'customer_id' => $customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'assigned_engineer_id' => $this->engineer->id,
            'report_submitted_at' => now(),
        ]);

        $this->visit = $this->ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);

        $this->visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'action' => 'Work completed',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        foreach ($this->tempFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    private function service(): TicketReportService
    {
        return app(TicketReportService::class);
    }

    private function bindWorkingPdfService(?callable $onGenerate = null): void
    {
        $this->mock(PdfReportService::class, function ($mock) use ($onGenerate) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () use ($onGenerate) {
                if ($onGenerate) {
                    $onGenerate();
                }
                $path = tempnam(sys_get_temp_dir(), 'ok').'.pdf';
                file_put_contents($path, '%PDF-1.4 current');
                $this->tempFiles[] = $path;

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });
    }

    private function bindFailingPdfService(): void
    {
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')
                ->andThrow(new \RuntimeException('render exploded'));
        });
    }

    private function seedSignature(SignatureRoleEnum $role, string $name, ?Carbon $at = null): TicketReportSignature
    {
        $at ??= now();

        $signature = TicketReportSignature::create([
            'ticket_visit_id' => $this->visit->id,
            'signed_by_role' => $role,
            'name' => $name,
            'source' => 'engineer_app',
            'signed_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        $signature->addMedia(UploadedFile::fake()->image('sig.png', 300, 120))
            ->toMediaCollection('signature');

        return $signature;
    }

    /** Attach a legacy report_pdf with NO fingerprint custom property. */
    private function seedLegacyPdf(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'legacy').'.pdf';
        file_put_contents($path, '%PDF-1.4 legacy');
        $this->tempFiles[] = $path;

        $this->visit->addMedia($path)
            ->preservingOriginal()
            ->usingFileName('legacy.pdf')
            ->toMediaCollection('report_pdf');

        $this->visit->unsetRelation('media');
    }

    private function currentFingerprint(): string
    {
        return $this->visit->fresh()->reportFingerprint();
    }

    private function storedFingerprint(): ?string
    {
        return $this->visit->fresh()->getFirstMedia('report_pdf')?->getCustomProperty('report_fingerprint');
    }

    private function actingAsAssignedEngineer(): void
    {
        $employee = Employee::firstOrCreate(
            ['username' => 'fp_eng'],
            [
                'name' => 'Assigned Engineer',
                'email' => 'fp_eng@test.com',
                'password' => bcrypt('password'),
                'type' => 'engineer',
                'employable_type' => Engineer::class,
                'employable_id' => $this->engineer->id,
                'is_active' => true,
            ]
        );
        Sanctum::actingAs($employee, ['engineer']);
    }

    private function downloadUrl(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/download";
    }

    // ── Timestamp collision is caught by the fingerprint ─────────────────────

    public function test_signature_in_the_same_second_as_the_pdf_is_stale(): void
    {
        $instant = Carbon::parse('2026-07-20 10:00:00');
        Carbon::setTestNow($instant);

        // PDF generated at 10:00:00 with a fingerprint for zero signatures.
        $this->bindWorkingPdfService();
        $this->service()->regenerateReportPdf($this->visit->fresh());
        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());

        // Signature added within the SAME second (timestamps tie).
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', $instant);

        // A timestamp comparison would miss this; the fingerprint catches it.
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
    }

    // ── Matching fingerprint is current ──────────────────────────────────────

    public function test_matching_fingerprint_is_current(): void
    {
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->bindWorkingPdfService();
        $this->service()->regenerateReportPdf($this->visit->fresh());

        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
        $this->assertSame($this->currentFingerprint(), $this->storedFingerprint());
    }

    // ── Each input changes the fingerprint ───────────────────────────────────

    public function test_adding_engineer_signature_changes_the_fingerprint(): void
    {
        $before = $this->currentFingerprint();

        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $this->assertNotSame($before, $this->currentFingerprint());
    }

    public function test_adding_customer_signature_changes_the_fingerprint(): void
    {
        $before = $this->currentFingerprint();

        $this->seedSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        $this->assertNotSame($before, $this->currentFingerprint());
    }

    public function test_updating_the_report_form_changes_the_fingerprint(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-20 10:00:00'));
        $before = $this->currentFingerprint();

        // Later edit: report_form.updated_at advances.
        Carbon::setTestNow(Carbon::parse('2026-07-20 10:05:00'));
        $this->visit->reportForm->update(['note' => 'updated note']);

        $this->assertNotSame($before, $this->currentFingerprint());
    }

    public function test_changing_the_configured_template_changes_the_fingerprint(): void
    {
        config(['reports.ticket_template' => 'reports.ticket-report']);
        $before = $this->currentFingerprint();

        config(['reports.ticket_template' => 'reports.ticket-report-quality']);

        $this->assertNotSame($before, $this->currentFingerprint());
    }

    // ── Legacy PDFs ──────────────────────────────────────────────────────────

    public function test_legacy_pdf_without_fingerprint_is_stale(): void
    {
        $this->seedLegacyPdf();

        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_legacy_pdf_becomes_current_after_one_regeneration(): void
    {
        $this->seedLegacyPdf();
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());

        $this->bindWorkingPdfService();
        $this->assertTrue($this->service()->ensureReportPdfCurrent($this->visit->fresh()));

        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
        $this->assertNotNull($this->storedFingerprint());
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
    }

    // ── Regeneration stores the fingerprint ──────────────────────────────────

    public function test_successful_regeneration_stores_the_fingerprint(): void
    {
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->bindWorkingPdfService();

        $this->assertTrue($this->service()->regenerateReportPdf($this->visit->fresh()));

        $this->assertSame($this->currentFingerprint(), $this->storedFingerprint());
    }

    // ── Repeated downloads with matching fingerprint do not regenerate ───────

    public function test_repeated_downloads_with_matching_fingerprint_do_not_regenerate(): void
    {
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $generateCalls = 0;
        $this->bindWorkingPdfService(function () use (&$generateCalls) {
            $generateCalls++;
        });

        // Establish a current PDF (one generation).
        $this->service()->regenerateReportPdf($this->visit->fresh());
        $this->assertSame(1, $generateCalls);

        $mediaId = $this->visit->fresh()->getFirstMedia('report_pdf')->id;

        $this->actingAsAssignedEngineer();
        $this->get($this->downloadUrl())->assertOk();
        $this->get($this->downloadUrl())->assertOk();

        // No further generations, same media row: not regenerated.
        $this->assertSame(1, $generateCalls);
        $this->assertSame($mediaId, $this->visit->fresh()->getFirstMedia('report_pdf')->id);
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
    }

    // ── Failed regeneration preserves the previous PDF and its fingerprint ───

    public function test_failed_regeneration_preserves_previous_pdf_and_fingerprint(): void
    {
        // First: a good PDF with fingerprint F for the engineer-only state.
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->bindWorkingPdfService();
        $this->service()->regenerateReportPdf($this->visit->fresh());

        $mediaId = $this->visit->fresh()->getFirstMedia('report_pdf')->id;
        $fingerprintF = $this->storedFingerprint();
        $this->assertNotNull($fingerprintF);

        // New signature makes the report stale, but regeneration now fails.
        $this->seedSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());

        $this->bindFailingPdfService();
        $this->assertFalse($this->service()->ensureReportPdfCurrent($this->visit->fresh()));

        // Previous PDF and its fingerprint are untouched.
        $media = $this->visit->fresh()->getMedia('report_pdf');
        $this->assertCount(1, $media);
        $this->assertSame($mediaId, $media->first()->id);
        $this->assertSame($fingerprintF, $media->first()->getCustomProperty('report_fingerprint'));
    }

    // ── Fingerprint shape ────────────────────────────────────────────────────

    public function test_fingerprint_is_a_sha256_hex_digest(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->currentFingerprint());
    }
}
