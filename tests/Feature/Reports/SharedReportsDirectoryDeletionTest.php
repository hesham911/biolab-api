<?php

namespace Tests\Feature\Reports;

use App\Enum\InstrumentWorkingStatusEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Enum\VisitSourceEnum;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Ticket;
use App\Models\TicketVisit;
use App\Services\CustomMediaPathGenerator;
use App\Services\V1\PdfReportService;
use App\Services\V1\Reports\ReportPdfNaming;
use App\Services\V1\TicketReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

/**
 * Report PDFs all live in one flat `reports/` directory, so a media item's
 * physical identity is its file name alone and Spatie's file remover deletes
 * from that directory by basename. Report file names are therefore versioned
 * per visit.
 *
 * These tests pin that behaviour end to end: the version a regeneration picks,
 * the file name it produces, that the replacement exists before anything is
 * retired, and that old versions never accumulate on disk.
 */
class SharedReportsDirectoryDeletionTest extends TestCase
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

        $this->visit = $this->makeVisit(1);
    }

    private function makeVisit(int $visitNo): TicketVisit
    {
        $visit = $this->ticket->visits()->create([
            'visit_no' => $visitNo,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);

        $visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'action' => 'Work completed',
        ]);

        return $visit;
    }

    private function tempPdf(string $marker = 'NEW'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'report').'.pdf';
        file_put_contents($path, '%PDF-1.4 '.$marker."\n%%EOF");

        return $path;
    }

    /** Make every render produce a valid PDF, so regeneration exercises the real flow. */
    private function stubRenderer(): void
    {
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')
                ->andReturnUsing(fn () => $this->tempPdf());
        });
    }

    private function regenerate(?TicketVisit $visit = null): bool
    {
        return app(TicketReportService::class)->regenerateReportPdf($visit ?? $this->visit);
    }

    private function currentMedia(?TicketVisit $visit = null): ?Media
    {
        return ($visit ?? $this->visit)->fresh()->getFirstMedia(ReportPdfNaming::COLLECTION);
    }

    /** The legacy, pre-fix production file name: keyed on visit_no, unversioned. */
    private function seedLegacyPdf(TicketVisit $visit, string $marker = 'LEGACY'): Media
    {
        return $visit->addMedia($this->tempPdf($marker))
            ->withCustomProperties(['report_fingerprint' => 'legacy-fingerprint'])
            ->usingFileName("ticket_{$visit->ticket_id}_visit_{$visit->visit_no}.pdf")
            ->toMediaCollection(ReportPdfNaming::COLLECTION);
    }

    // ── Storage layout is deliberately unchanged ────────────────────────────

    public function test_report_pdfs_still_use_the_flat_reports_directory(): void
    {
        $this->stubRenderer();
        $this->assertTrue($this->regenerate());

        $media = $this->currentMedia();

        $this->assertSame('reports/', app(CustomMediaPathGenerator::class)->getPath($media));
        $this->assertSame('reports', dirname($media->getPathRelativeToRoot()));
    }

    /**
     * Why report file names must be unique: Spatie's DefaultFileRemover deletes
     * every file in the media's directory whose basename matches, with no
     * notion of which media owns it. Two media sharing a name share one file.
     * This characterises the vendor behaviour the versioning defends against.
     */
    public function test_vendor_file_remover_deletes_by_basename_across_media(): void
    {
        $visitB = $this->makeVisit(2);

        $a = $this->visit->addMedia($this->tempPdf('A'))
            ->usingFileName('collide.pdf')
            ->toMediaCollection(ReportPdfNaming::COLLECTION);
        $b = $visitB->addMedia($this->tempPdf('B'))
            ->usingFileName('collide.pdf')
            ->toMediaCollection(ReportPdfNaming::COLLECTION);

        $this->assertSame($a->getPathRelativeToRoot(), $b->getPathRelativeToRoot());

        $a->delete();

        $this->assertNotNull($b->fresh(), 'Media row B survives.');
        Storage::disk('public')->assertMissing($b->getPathRelativeToRoot());
    }

    // ── TEST 1 — First generation ──────────────────────────────────────────

    public function test_first_generation_produces_version_one(): void
    {
        $this->stubRenderer();

        $this->assertTrue($this->regenerate());

        $media = $this->currentMedia();

        $this->assertSame(1, $media->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY));
        $this->assertSame("ticket_{$this->ticket->id}_visit_{$this->visit->id}_v1.pdf", $media->file_name);
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
        $this->assertCount(1, $this->visit->fresh()->getMedia(ReportPdfNaming::COLLECTION));
    }

    // ── TEST 2 — Same-visit regeneration ───────────────────────────────────

    public function test_regeneration_writes_v2_and_removes_v1(): void
    {
        $this->stubRenderer();

        $this->regenerate();
        $v1 = $this->currentMedia();
        $v1Path = $v1->getPathRelativeToRoot();
        Storage::disk('public')->assertExists($v1Path);

        $this->assertTrue($this->regenerate());

        $v2 = $this->currentMedia();

        $this->assertNotSame($v1->id, $v2->id);
        $this->assertSame(2, $v2->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY));
        $this->assertSame("ticket_{$this->ticket->id}_visit_{$this->visit->id}_v2.pdf", $v2->file_name);

        // The replacement is on disk and the previous version is gone.
        Storage::disk('public')->assertExists($v2->getPathRelativeToRoot());
        Storage::disk('public')->assertMissing($v1Path);

        $this->assertNull(Media::find($v1->id), 'Old media row is deleted.');
        $this->assertNotNull(Media::find($v2->id), 'New media row exists.');
        $this->assertCount(1, $this->visit->fresh()->getMedia(ReportPdfNaming::COLLECTION));
    }

    // ── TEST 3 — Repeated regeneration must not leak disk ──────────────────

    public function test_five_regenerations_leave_one_row_and_one_file(): void
    {
        $this->stubRenderer();

        $seenVersions = [];
        $stalePaths = [];

        for ($i = 1; $i <= 5; $i++) {
            $this->assertTrue($this->regenerate(), "Regeneration {$i} succeeded.");

            $media = $this->currentMedia();
            $seenVersions[] = $media->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY);

            if ($i < 5) {
                $stalePaths[] = $media->getPathRelativeToRoot();
            }
        }

        $this->assertSame([1, 2, 3, 4, 5], $seenVersions);

        $current = $this->currentMedia();
        $this->assertSame("ticket_{$this->ticket->id}_visit_{$this->visit->id}_v5.pdf", $current->file_name);

        // Exactly one row, exactly one file.
        $this->assertCount(1, $this->visit->fresh()->getMedia(ReportPdfNaming::COLLECTION));
        Storage::disk('public')->assertExists($current->getPathRelativeToRoot());

        foreach ($stalePaths as $stale) {
            Storage::disk('public')->assertMissing($stale);
        }

        $this->assertCount(
            1,
            Storage::disk('public')->files('reports'),
            'Exactly one report PDF remains on disk.'
        );
    }

    // ── TEST 4 — Different visits are untouched ────────────────────────────

    public function test_regenerating_one_visit_keeps_another_visits_pdf(): void
    {
        $this->stubRenderer();

        $visitB = $this->makeVisit(2);

        $this->regenerate($visitB);
        $bPath = $this->currentMedia($visitB)->getPathRelativeToRoot();

        $this->regenerate();
        $this->regenerate();

        Storage::disk('public')->assertExists($bPath);
        $this->assertCount(1, $visitB->fresh()->getMedia(ReportPdfNaming::COLLECTION));
    }

    // ── TEST 5 — Legacy (unversioned) report replacement ───────────────────

    public function test_legacy_report_is_replaced_by_version_one(): void
    {
        $legacy = $this->seedLegacyPdf($this->visit);
        $legacyPath = $legacy->getPathRelativeToRoot();

        $this->assertSame("ticket_{$this->ticket->id}_visit_1.pdf", $legacy->file_name);
        $this->assertNull($legacy->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY));
        Storage::disk('public')->assertExists($legacyPath);

        $this->stubRenderer();
        $this->assertTrue($this->regenerate());

        $media = $this->currentMedia();

        // Legacy counts as version 0, so the first post-fix report is v1.
        $this->assertSame(1, $media->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY));
        $this->assertSame("ticket_{$this->ticket->id}_visit_{$this->visit->id}_v1.pdf", $media->file_name);

        Storage::disk('public')->assertExists($media->getPathRelativeToRoot());
        Storage::disk('public')->assertMissing($legacyPath);
        $this->assertNull(Media::find($legacy->id));
        $this->assertCount(1, $this->visit->fresh()->getMedia(ReportPdfNaming::COLLECTION));
    }

    public function test_legacy_media_row_is_not_mutated_when_never_regenerated(): void
    {
        $legacy = $this->seedLegacyPdf($this->visit);
        $before = $legacy->only(['file_name', 'custom_properties', 'size']);

        // A different visit regenerating must not touch this row or its file.
        $this->stubRenderer();
        $this->regenerate($this->makeVisit(2));

        $legacy->refresh();

        $this->assertSame($before, $legacy->only(['file_name', 'custom_properties', 'size']));
        $this->assertNull($legacy->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY));
        Storage::disk('public')->assertExists($legacy->getPathRelativeToRoot());
    }

    // ── TEST 6 — A failed replacement never destroys the working report ────

    public function test_render_failure_keeps_previous_report(): void
    {
        $this->stubRenderer();
        $this->regenerate();

        $existing = $this->currentMedia();
        $existingPath = $existing->getPathRelativeToRoot();

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')
                ->andThrow(new \RuntimeException('render exploded'));
        });

        $this->assertFalse($this->regenerate());

        $this->assertNotNull(Media::find($existing->id), 'Previous media row still exists.');
        Storage::disk('public')->assertExists($existingPath);
        $this->assertCount(1, $this->visit->fresh()->getMedia(ReportPdfNaming::COLLECTION));
    }

    public function test_invalid_render_keeps_previous_report(): void
    {
        $this->stubRenderer();
        $this->regenerate();

        $existing = $this->currentMedia();
        $existingPath = $existing->getPathRelativeToRoot();

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'bad').'.pdf';
                file_put_contents($path, 'not a pdf at all');

                return $path;
            });
        });

        $this->assertFalse($this->regenerate());

        $this->assertNotNull(Media::find($existing->id));
        Storage::disk('public')->assertExists($existingPath);
        $this->assertCount(1, $this->visit->fresh()->getMedia(ReportPdfNaming::COLLECTION));
    }

    /**
     * The post-attach guard is what makes "retire the old report" safe: if the
     * stored file is not physically there, the replacement is rejected before
     * anything is deleted.
     */
    public function test_stored_pdf_guard_rejects_a_media_whose_file_is_missing(): void
    {
        $this->stubRenderer();
        $this->regenerate();

        $media = $this->currentMedia();

        $assert = new \ReflectionMethod(TicketReportService::class, 'assertStoredPdfIsIntact');
        $assert->setAccessible(true);
        $service = app(TicketReportService::class);

        // Present and valid: passes.
        $assert->invoke($service, $media);

        Storage::disk('public')->delete($media->getPathRelativeToRoot());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Stored report PDF is missing');
        $assert->invoke($service, $media);
    }

    public function test_stored_pdf_guard_rejects_a_non_pdf_file(): void
    {
        $this->stubRenderer();
        $this->regenerate();

        $media = $this->currentMedia();
        Storage::disk('public')->put($media->getPathRelativeToRoot(), 'not a pdf');

        $assert = new \ReflectionMethod(TicketReportService::class, 'assertStoredPdfIsIntact');
        $assert->setAccessible(true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not a valid PDF');
        $assert->invoke(app(TicketReportService::class), $media);
    }

    // ── TEST 7 — Version property and file name always agree ───────────────

    public function test_report_version_property_always_matches_the_file_name(): void
    {
        $this->stubRenderer();

        for ($i = 1; $i <= 4; $i++) {
            $this->regenerate();

            $media = $this->currentMedia();
            $version = $media->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY);

            $this->assertIsInt($version);
            $this->assertSame($i, $version);
            $this->assertStringEndsWith("_v{$version}.pdf", $media->file_name);
            $this->assertSame(
                ReportPdfNaming::fileNameFor($this->visit, $version),
                $media->file_name,
                'File name is derived from the stored version, not parsed from disk.'
            );
        }
    }

    public function test_fingerprint_is_preserved_alongside_the_version(): void
    {
        $this->stubRenderer();
        $this->regenerate();

        $media = $this->currentMedia();

        $this->assertSame(
            $this->visit->fresh()->reportFingerprint(),
            $media->getCustomProperty('report_fingerprint')
        );
        $this->assertSame(1, $media->getCustomProperty(ReportPdfNaming::VERSION_PROPERTY));
        $this->assertFalse($this->visit->fresh()->reportPdfIsStale());
    }

    // ── Filenames are keyed on the visit primary key, not visit_no ─────────

    public function test_file_name_uses_the_visit_primary_key_not_visit_no(): void
    {
        $this->stubRenderer();

        // A second ticket restarts visit_no at 1 while primary keys keep
        // climbing, so id and visit_no are guaranteed to diverge here.
        $otherTicket = Ticket::create([
            'customer_id' => $this->ticket->customer_id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        $visit = $otherTicket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);
        $visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'action' => 'Work completed',
        ]);

        $this->assertSame(1, $visit->visit_no);
        $this->assertNotSame($visit->visit_no, $visit->id, 'visit_no and the primary key differ here.');

        $this->regenerate($visit);

        $media = $this->currentMedia($visit);

        $this->assertSame(
            "ticket_{$otherTicket->id}_visit_{$visit->id}_v1.pdf",
            $media->file_name
        );
        $this->assertStringNotContainsString("_visit_{$visit->visit_no}_v", $media->file_name);
    }
}
