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
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The stored report PDF must survive a failed regeneration: the replacement is
 * rendered and validated before the previous file is retired, and temp files
 * never accumulate.
 */
class ReportPdfReplacementSafetyTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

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

        $employee = Employee::create([
            'name' => 'Test Engineer',
            'username' => 'pdf_safety_eng',
            'email' => 'pdf_safety_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $this->engineer->id,
            'is_active' => true,
        ]);

        Sanctum::actingAs($employee, ['engineer']);
    }

    /**
     * Put a known PDF in the report_pdf collection to stand in for a previously
     * generated report.
     */
    private function seedExistingPdf(string $marker = 'ORIGINAL'): \Spatie\MediaLibrary\MediaCollections\Models\Media
    {
        $path = tempnam(sys_get_temp_dir(), 'seed').'.pdf';
        file_put_contents($path, '%PDF-1.4 '.$marker);

        return $this->visit->addMedia($path)
            ->usingFileName('existing.pdf')
            ->toMediaCollection('report_pdf');
    }

    private function signUrl(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature";
    }

    /**
     * @return array<string, mixed>
     */
    private function enginerSignaturePayload(): array
    {
        return [
            'name' => 'Eng. Ahmed',
            'signature' => UploadedFile::fake()->image('eng.png', 300, 120),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ];
    }

    private function tmpDir(): string
    {
        return storage_path('app/public/tmp');
    }

    /**
     * @return array<int, string>
     */
    private function tmpFiles(): array
    {
        return glob($this->tmpDir().'/*') ?: [];
    }

    private const PDF_WARNING = 'The signature was saved and the ticket status was updated. The PDF report could not be refreshed yet; it will be regenerated automatically the next time the report is opened. Do not resubmit the signature.';

    // ── Post-commit PDF failure: signature saved, previous PDF kept ───────────
    //
    // PDF regeneration now runs AFTER the signature transaction commits, so a
    // regeneration failure never rolls back the saved signature. The endpoint
    // returns 200 with a clear warning (never a misleading 500 that would tempt
    // the client to resubmit and hit a duplicate-signature conflict), and the
    // previously stored PDF stays intact and downloadable.

    public function test_generation_failure_saves_signature_and_keeps_previous_pdf(): void
    {
        $existing = $this->seedExistingPdf();
        $existingPath = $existing->getPath();

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')
                ->andThrow(new \RuntimeException('render exploded'));
        });

        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200)
            ->assertJson(['message' => self::PDF_WARNING]);

        $visit = $this->visit->fresh();
        $media = $visit->getMedia('report_pdf');

        // Previous PDF untouched.
        $this->assertCount(1, $media);
        $this->assertSame($existing->id, $media->first()->id);
        $this->assertFileExists($existingPath);
        $this->assertStringContainsString('ORIGINAL', file_get_contents($existingPath));

        // Signature is durably saved (committed before regeneration).
        $this->assertSame(1, $visit->signatures()->count());
    }

    public function test_invalid_generated_pdf_saves_signature_and_keeps_previous_pdf(): void
    {
        $existing = $this->seedExistingPdf();
        $existingPath = $existing->getPath();

        // Returns a file that exists but is not a PDF: validation must reject it.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'bad').'.pdf';
                file_put_contents($path, 'this is not a pdf');

                return $path;
            });
        });

        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200)
            ->assertJson(['message' => self::PDF_WARNING]);

        $media = $this->visit->fresh()->getMedia('report_pdf');

        $this->assertCount(1, $media);
        $this->assertSame($existing->id, $media->first()->id);
        $this->assertStringContainsString('ORIGINAL', file_get_contents($existingPath));
        $this->assertSame(1, $this->visit->fresh()->signatures()->count());
    }

    public function test_empty_generated_pdf_saves_signature_and_keeps_previous_pdf(): void
    {
        $existing = $this->seedExistingPdf();

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'empty').'.pdf';
                file_put_contents($path, '');

                return $path;
            });
        });

        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200)
            ->assertJson(['message' => self::PDF_WARNING]);

        $media = $this->visit->fresh()->getMedia('report_pdf');
        $this->assertCount(1, $media);
        $this->assertSame($existing->id, $media->first()->id);
        $this->assertSame(1, $this->visit->fresh()->signatures()->count());
    }

    public function test_report_pdf_attachment_failure_saves_signature_and_keeps_previous_pdf(): void
    {
        $existing = $this->seedExistingPdf();
        $existingPath = $existing->getPath();

        // The PDF renders and validates fine; the failure is injected into the
        // media-library write of the report_pdf collection specifically, so the
        // signature media (written earlier, in the committed transaction) is
        // untouched and only the post-commit replacement fails.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'new').'.pdf';
                file_put_contents($path, '%PDF-1.4 REPLACEMENT');

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

        // Fail only the report_pdf attachment. A Mockery proxied partial over
        // the REAL Filesystem forwards every non-matching call (signature media,
        // conversions) to the fully-constructed real instance, so only the
        // post-commit report_pdf write throws.
        $realFilesystem = $this->app->make(\Spatie\MediaLibrary\MediaCollections\Filesystem::class);
        $proxy = \Mockery::mock($realFilesystem);
        // Most-specific expectation first: report_pdf writes throw.
        $proxy->shouldReceive('add')
            ->withArgs(function (...$args) {
                $media = $args[1] ?? null;

                return $media && $media->collection_name === 'report_pdf';
            })
            ->andThrow(new \RuntimeException('disk write failed'));
        // Every other add() call (signature media, conversions) runs for real.
        $proxy->shouldReceive('add')->passthru();
        $this->instance(\Spatie\MediaLibrary\MediaCollections\Filesystem::class, $proxy);

        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200)
            ->assertJson(['message' => self::PDF_WARNING]);

        $visit = $this->visit->fresh();
        $media = $visit->getMedia('report_pdf');

        // Previous PDF intact, no orphan media row from the failed attachment.
        $this->assertCount(1, $media);
        $this->assertSame($existing->id, $media->first()->id);
        $this->assertFileExists($existingPath);
        $this->assertStringContainsString('ORIGINAL', file_get_contents($existingPath));

        // Signature still saved (committed before the failed regeneration).
        $this->assertSame(1, $visit->signatures()->count());
    }

    // ── Success replaces only after the new PDF is valid ─────────────────────

    public function test_successful_regeneration_replaces_the_previous_pdf(): void
    {
        $existing = $this->seedExistingPdf();
        $existingPath = $existing->getPath();

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'new').'.pdf';
                file_put_contents($path, '%PDF-1.4 REPLACEMENT');

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200);

        $media = $this->visit->fresh()->getMedia('report_pdf');

        // Exactly one PDF, and it is the new one.
        $this->assertCount(1, $media);
        $this->assertNotSame($existing->id, $media->first()->id);
        $this->assertStringContainsString('REPLACEMENT', file_get_contents($media->first()->getPath()));

        // The superseded file is gone, with no media record pointing at it.
        $this->assertFileDoesNotExist($existingPath);
        $this->assertDatabaseMissing('media', ['id' => $existing->id]);
    }

    // ── Temp file hygiene and uniqueness ─────────────────────────────────────

    public function test_temp_files_are_cleaned_up_after_a_successful_regeneration(): void
    {
        $before = $this->tmpFiles();

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'ok').'.pdf';
                file_put_contents($path, '%PDF-1.4 ok');

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200);

        $this->assertSame($before, $this->tmpFiles());
    }

    public function test_temp_files_are_cleaned_up_after_a_failed_regeneration(): void
    {
        $this->seedExistingPdf();
        $before = $this->tmpFiles();

        $generated = [];
        $this->mock(PdfReportService::class, function ($mock) use (&$generated) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () use (&$generated) {
                // Not a PDF: rejected by validation before anything is replaced.
                $path = tempnam(sys_get_temp_dir(), 'bad').'.pdf';
                file_put_contents($path, 'this is not a pdf');
                $generated[] = $path;

                return $path;
            });
        });

        // Post-commit regeneration fails non-fatally: 200 with the warning.
        $this->postJson($this->signUrl(), $this->enginerSignaturePayload())
            ->assertStatus(200)
            ->assertJson(['message' => self::PDF_WARNING]);

        $this->assertSame($before, $this->tmpFiles());

        // The rendered temp file itself was released too.
        foreach ($generated as $path) {
            $this->assertFileDoesNotExist($path);
        }
    }

    /**
     * Two renders of the same visit must not collide on a shared temp path.
     */
    public function test_temp_pdf_filenames_are_unique_between_generations(): void
    {
        // Real service needs the real disk: generateTicketReport() writes via
        // Storage::disk('public') but verifies via storage_path(), so drop the
        // fake registered in setUp().
        Storage::forgetDisk('public');

        $service = new PdfReportService;

        $first = $service->generateTicketReport($this->ticket, $this->visit);
        $second = $service->generateTicketReport($this->ticket, $this->visit);

        $this->assertNotSame($first, $second);

        @unlink($first);
        @unlink($second);
    }
}
