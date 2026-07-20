<?php

namespace Tests\Feature\Reports;

use App\Enum\InstrumentWorkingStatusEnum;
use App\Enum\SignatureRoleEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Enum\VisitSourceEnum;
use App\Models\Customer;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lock-ordering and cleanup-ownership guarantees for PDF replacement.
 *
 * Genuine multi-process concurrency cannot be reproduced under RefreshDatabase
 * (it pins a single connection per test), so these tests assert the two
 * properties that make concurrency safe directly:
 *   1. the media snapshot is taken while the advisory lock is held, and
 *   2. failure cleanup only ever removes media created by the failing attempt,
 *      never a PDF produced by another (successful) regeneration.
 */
class ReportPdfConcurrencyOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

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
        $engineer = Engineer::factory()->create(['is_active' => true]);

        $this->ticket = Ticket::create([
            'customer_id' => $customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'assigned_engineer_id' => $engineer->id,
            'report_submitted_at' => now(),
        ]);

        $this->visit = $this->ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);

        $this->visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'action' => 'Work completed',
        ]);

        // A signature so the report is considered regenerable.
        TicketReportSignature::create([
            'ticket_visit_id' => $this->visit->id,
            'signed_by_role' => SignatureRoleEnum::ENGINEER,
            'name' => 'Eng. Ahmed',
            'source' => 'engineer_app',
            'signed_at' => Carbon::now()->subMinute(),
            'created_at' => Carbon::now()->subMinute(),
            'updated_at' => Carbon::now()->subMinute(),
        ])->addMedia(UploadedFile::fake()->image('sig.png', 300, 120))->toMediaCollection('signature');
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

    private function service(): TicketReportService
    {
        return app(TicketReportService::class);
    }

    private function lockName(): string
    {
        $database = DB::connection()->getDatabaseName();

        return substr("report_pdf:{$database}:{$this->visit->id}", 0, 64);
    }

    /**
     * (#1) The snapshot is taken after the lock: prove the advisory lock is held
     * throughout replaceStoredPdf by checking, from a second connection, that
     * the lock is in use at the moment generation runs (which happens after the
     * snapshot inside the same locked callback).
     */
    public function test_snapshot_runs_while_the_advisory_lock_is_held(): void
    {
        $lockName = $this->lockName();
        $lockHeldDuringRegeneration = null;

        $this->mock(PdfReportService::class, function ($mock) use ($lockName, &$lockHeldDuringRegeneration) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () use ($lockName, &$lockHeldDuringRegeneration) {
                // Independent session: IS_FREE_LOCK returns 0 while the lock is held.
                $probe = app('db')->connectUsing(
                    'lock_probe',
                    config('database.connections.'.config('database.default'))
                );
                $free = $probe->selectOne('SELECT IS_FREE_LOCK(?) AS free', [$lockName]);
                $lockHeldDuringRegeneration = ((int) $free->free) === 0;
                $probe->disconnect();

                $path = tempnam(sys_get_temp_dir(), 'ok').'.pdf';
                file_put_contents($path, '%PDF-1.4 current');
                $this->tempFiles[] = $path;

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

        $this->assertTrue($this->service()->regenerateReportPdf($this->visit->fresh()));
        $this->assertTrue($lockHeldDuringRegeneration, 'the advisory lock must be held during regeneration/snapshot');

        // And released afterwards.
        $free = DB::selectOne('SELECT IS_FREE_LOCK(?) AS free', [$this->lockName()]);
        $this->assertSame(1, (int) $free->free);
    }

    /**
     * (#2) Two sequential regenerations leave exactly one permanent PDF.
     */
    public function test_two_sequential_regenerations_leave_one_pdf(): void
    {
        $this->bindWorkingPdfService();

        $this->service()->regenerateReportPdf($this->visit->fresh());
        $this->service()->regenerateReportPdf($this->visit->fresh());

        $this->assertCount(1, $this->visit->fresh()->getMedia('report_pdf'));
    }

    /**
     * (#3) A failed regeneration must NOT delete the PDF produced by a previous
     * successful regeneration.
     */
    public function test_failed_regeneration_does_not_delete_a_prior_successful_pdf(): void
    {
        // First: a successful regeneration produces PDF A.
        $this->bindWorkingPdfService();
        $this->assertTrue($this->service()->regenerateReportPdf($this->visit->fresh()));
        $pdfA = $this->visit->fresh()->getFirstMedia('report_pdf');
        $this->assertNotNull($pdfA);

        // Then: a later regeneration fails.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andThrow(new \RuntimeException('boom'));
        });
        $this->assertFalse($this->service()->regenerateReportPdf($this->visit->fresh()));

        // PDF A survives untouched — exactly one media, same id, file present.
        $media = $this->visit->fresh()->getMedia('report_pdf');
        $this->assertCount(1, $media);
        $this->assertSame($pdfA->id, $media->first()->id);
        $this->assertFileExists($media->first()->getPath());
    }

    /**
     * (#4) Failure cleanup removes only the media created by the failing attempt
     * (the orphan row persisted mid-attach), restoring the exact prior media set.
     */
    public function test_failure_cleanup_removes_only_the_failing_attempts_media(): void
    {
        // Establish a valid prior PDF A.
        $this->bindWorkingPdfService();
        $this->service()->regenerateReportPdf($this->visit->fresh());
        $priorIds = $this->visit->fresh()->getMedia('report_pdf')->pluck('id')->all();
        $this->assertCount(1, $priorIds);

        // Next regeneration renders + validates fine but fails only the
        // report_pdf attach, leaving an orphan row for the failing attempt.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'new').'.pdf';
                file_put_contents($path, '%PDF-1.4 REPLACEMENT');
                $this->tempFiles[] = $path;

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

        $realFilesystem = $this->app->make(\Spatie\MediaLibrary\MediaCollections\Filesystem::class);
        $proxy = \Mockery::mock($realFilesystem);
        $proxy->shouldReceive('add')
            ->withArgs(fn (...$args) => ($args[1] ?? null) && $args[1]->collection_name === 'report_pdf')
            ->andThrow(new \RuntimeException('disk write failed'));
        $proxy->shouldReceive('add')->passthru();
        $this->instance(\Spatie\MediaLibrary\MediaCollections\Filesystem::class, $proxy);

        $this->assertFalse($this->service()->regenerateReportPdf($this->visit->fresh()));

        // Exactly the prior media set remains — the failing attempt's row is gone.
        $afterIds = $this->visit->fresh()->getMedia('report_pdf')->pluck('id')->all();
        $this->assertEqualsCanonicalizing($priorIds, $afterIds);
    }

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
}
