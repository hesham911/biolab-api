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
 * Recovery guarantees for a post-commit PDF regeneration that fails: the
 * signature and final status stay committed, the previous PDF stays
 * downloadable, staleness is derived from committed data (no cache), and an
 * idempotent, lock-protected retry brings the report up to date without
 * resubmitting the signature.
 */
class ReportPdfRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

    private Customer $customer;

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
        $this->customer = Customer::create([
            'organization_id' => $organization->id, 'type' => 'owner', 'is_active' => true,
        ]);

        $this->engineer = Engineer::factory()->create(['is_active' => true]);

        $this->ticket = Ticket::create([
            'customer_id' => $this->customer->id,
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
        foreach ($this->tempFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    /**
     * Bind a PdfReportService whose render succeeds, returning a real valid PDF.
     */
    private function bindWorkingPdfService(): void
    {
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'ok').'.pdf';
                file_put_contents($path, '%PDF-1.4 current');
                $this->tempFiles[] = $path;

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });
    }

    /**
     * Bind a PdfReportService whose render always throws.
     */
    private function bindFailingPdfService(): void
    {
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')
                ->andThrow(new \RuntimeException('render exploded'));
        });
    }

    private function actingAsAssignedEngineer(): void
    {
        $employee = Employee::firstOrCreate(
            ['username' => 'recovery_eng'],
            [
                'name' => 'Assigned Engineer',
                'email' => 'recovery_eng@test.com',
                'password' => bcrypt('password'),
                'type' => 'engineer',
                'employable_type' => Engineer::class,
                'employable_id' => $this->engineer->id,
                'is_active' => true,
            ]
        );
        Sanctum::actingAs($employee, ['engineer']);
    }

    private function signUrl(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature";
    }

    private function downloadUrl(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/download";
    }

    private function seedSignature(SignatureRoleEnum $role, string $name, ?Carbon $at = null): TicketReportSignature
    {
        $signature = TicketReportSignature::create([
            'ticket_visit_id' => $this->visit->id,
            'signed_by_role' => $role,
            'name' => $name,
            'source' => 'engineer_app',
            'signed_at' => $at ?? now(),
            'created_at' => $at ?? now(),
            'updated_at' => $at ?? now(),
        ]);

        $signature->addMedia(UploadedFile::fake()->image('sig.png', 300, 120))
            ->toMediaCollection('signature');

        return $signature;
    }

    private function service(): TicketReportService
    {
        return app(TicketReportService::class);
    }

    // ── Staleness detection (durable, no cache) ──────────────────────────────

    public function test_report_without_a_pdf_is_stale(): void
    {
        // A submitted report should carry a PDF; a missing one means an earlier
        // generation failed and must be regenerated. Deterministic rule:
        // missing PDF → stale, regardless of signatures.
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_report_without_signatures_is_current_once_its_pdf_is_generated(): void
    {
        // No signatures, but a freshly generated PDF whose fingerprint matches
        // the current data is current.
        $this->bindWorkingPdfService();
        $this->assertTrue($this->service()->regenerateReportPdf($this->visit->fresh()));

        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_report_is_stale_when_signature_exists_but_no_pdf(): void
    {
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_report_is_stale_when_pdf_predates_latest_signature(): void
    {
        // A PDF stored before the signature (e.g. at report submit).
        $this->seedReportPdf(Carbon::now()->subMinutes(10));
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now());

        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_report_is_current_after_a_successful_regeneration(): void
    {
        $this->bindWorkingPdfService();
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());

        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
        $this->assertTrue($this->service()->regenerateReportPdf($this->visit->fresh()));
        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
    }

    // ── Signature commit survives PDF failure (recovery preconditions) ───────

    public function test_pdf_failure_after_second_signature_keeps_signature_and_final_status(): void
    {
        $this->bindFailingPdfService();
        $this->actingAsAssignedEngineer();

        // First signature (engineer) — keeps need_signature.
        $this->postJson($this->signUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => UploadedFile::fake()->image('eng.png', 300, 120),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ])->assertStatus(200);

        // Second signature (customer) completes the ticket, but the PDF fails.
        $response = $this->postJson($this->signUrl(), [
            'name' => 'Lab Senior',
            'signature' => UploadedFile::fake()->image('cust.png', 300, 120),
            'signed_by_role' => SignatureRoleEnum::CUSTOMER->value,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'The signature was saved and the ticket status was updated. The PDF report could not be refreshed yet; it will be regenerated automatically the next time the report is opened. Do not resubmit the signature.');

        // Signature and final status committed despite the PDF failure.
        $this->assertTrue($this->visit->fresh()->hasAllSignatures());
        $this->assertSame(TicketStatusEnum::COMPLETE, $this->ticket->fresh()->status);
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_failed_regeneration_keeps_previous_pdf_downloadable(): void
    {
        // A valid previous PDF exists (from an earlier state).
        $this->seedReportPdf(Carbon::now()->subMinutes(5), 'PREVIOUS');
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now());

        // Regeneration fails; previous PDF must remain.
        $this->bindFailingPdfService();
        $this->assertFalse($this->service()->regenerateReportPdf($this->visit->fresh()));

        $media = $this->visit->fresh()->getMedia('report_pdf');
        $this->assertCount(1, $media);
        $this->assertStringContainsString('PREVIOUS', file_get_contents($media->first()->getPath()));
    }

    // ── Retry path: idempotent, no resubmission ──────────────────────────────

    public function test_retry_without_resubmitting_signature_succeeds(): void
    {
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());

        // Retry regeneration only — no signature is resubmitted.
        $this->bindWorkingPdfService();
        $this->assertTrue($this->service()->ensureReportPdfCurrent($this->visit->fresh()));

        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
        $this->assertSame(1, $this->visit->fresh()->signatures()->count());
    }

    public function test_running_retry_repeatedly_is_idempotent(): void
    {
        $this->bindWorkingPdfService();
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());

        $this->service()->ensureReportPdfCurrent($this->visit->fresh());
        $this->service()->ensureReportPdfCurrent($this->visit->fresh());
        $this->service()->ensureReportPdfCurrent($this->visit->fresh());

        // Exactly one current PDF, no duplicates.
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
    }

    public function test_ensure_current_is_a_noop_when_already_current(): void
    {
        $this->bindWorkingPdfService();
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());

        $this->service()->regenerateReportPdf($this->visit->fresh());
        $mediaId = $this->visit->fresh()->getFirstMedia('report_pdf')->id;

        // Already current → ensureReportPdfCurrent must not replace the media.
        $this->assertTrue($this->service()->ensureReportPdfCurrent($this->visit->fresh()));
        $this->assertSame($mediaId, $this->visit->fresh()->getFirstMedia('report_pdf')->id);
    }

    // ── Application-invoked retry via the download endpoint ───────────────────

    public function test_download_endpoint_regenerates_a_stale_report(): void
    {
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());

        $this->bindWorkingPdfService();
        $this->actingAsAssignedEngineer();

        $this->get($this->downloadUrl())->assertOk();

        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
    }

    public function test_download_serves_previous_pdf_when_retry_still_fails(): void
    {
        $this->seedReportPdf(Carbon::now()->subMinutes(5), 'PREVIOUS');
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now());

        $this->bindFailingPdfService();
        $this->actingAsAssignedEngineer();

        // Download still succeeds by serving the previous PDF; staleness remains
        // (failure is not hidden).
        $this->get($this->downloadUrl())->assertOk();
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
    }

    // ── Notification failure does not block the retry path ───────────────────

    public function test_notification_failure_does_not_prevent_retry(): void
    {
        // First regeneration (post-commit) fails and a notification also throws.
        $this->bindFailingPdfService();
        $this->partialMock(\App\Services\V1\Auth\Otp\WhatsappSender::class, function ($mock) {
            $mock->shouldReceive('sendPlain')->andThrow(new \RuntimeException('provider down'));
        });

        // Ensure the WhatsApp branch is exercised.
        $this->engineer->update(['whatsapp_notifications' => true]);
        $this->actingAsAssignedEngineer();

        $this->postJson($this->signUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => UploadedFile::fake()->image('eng.png', 300, 120),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ])->assertStatus(200);

        // The report is stale and the signature saved despite both failures.
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());
        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));

        // The retry path still works afterwards (was not blocked by the
        // notification failure).
        $this->bindWorkingPdfService();
        $this->assertTrue($this->service()->ensureReportPdfCurrent($this->visit->fresh()));
        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
    }

    // ── No cache used for locking or failure state ───────────────────────────

    public function test_no_cache_is_used_for_regeneration_or_failure_state(): void
    {
        \Illuminate\Support\Facades\Cache::spy();

        // Failing regeneration (records failure state) then a successful retry.
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());

        $this->bindFailingPdfService();
        $this->assertFalse($this->service()->ensureReportPdfCurrent($this->visit->fresh()));

        // Staleness (the failure signal) is read straight from the database.
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());

        $this->bindWorkingPdfService();
        $this->assertTrue($this->service()->ensureReportPdfCurrent($this->visit->fresh()));

        // No cache lock and no cache-based state at any point.
        \Illuminate\Support\Facades\Cache::shouldNotHaveReceived('lock');
        \Illuminate\Support\Facades\Cache::shouldNotHaveReceived('get');
        \Illuminate\Support\Facades\Cache::shouldNotHaveReceived('put');
        \Illuminate\Support\Facades\Cache::shouldNotHaveReceived('remember');
    }

    // ── Admin command recovery ───────────────────────────────────────────────

    public function test_regenerate_stale_command_fixes_stale_reports(): void
    {
        $this->bindWorkingPdfService();
        $this->seedSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed', Carbon::now()->subMinute());
        $this->assertTrue($this->visit->fresh()->reportPdfIsStale());

        $this->artisan('reports:regenerate-stale', ['--visit' => $this->visit->id])
            ->assertExitCode(0);

        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
    }

    /**
     * Store a report_pdf media with an explicit created_at so staleness can be
     * asserted deterministically.
     */
    private function seedReportPdf(Carbon $createdAt, string $marker = 'SEED'): void
    {
        $path = tempnam(sys_get_temp_dir(), 'seed').'.pdf';
        file_put_contents($path, '%PDF-1.4 '.$marker);
        $this->tempFiles[] = $path;

        $media = $this->visit->addMedia($path)
            ->preservingOriginal()
            ->usingFileName('existing.pdf')
            ->toMediaCollection('report_pdf');

        // Force the stored created_at (media timestamps default to now()).
        $media->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        $this->visit->unsetRelation('media');
    }
}
