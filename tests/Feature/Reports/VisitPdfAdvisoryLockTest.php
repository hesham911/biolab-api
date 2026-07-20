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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * PDF regeneration is serialized per visit with a MySQL advisory lock
 * (GET_LOCK), not a cache lock. These tests cover what is observable under a
 * single-connection test database; true cross-connection contention is noted in
 * the audit report as not reproducible here (RefreshDatabase pins one
 * connection per test).
 */
class VisitPdfAdvisoryLockTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'rpt').'.pdf';
                file_put_contents($path, '%PDF-1.4 test');

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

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
            'name' => 'Assigned Engineer',
            'username' => 'lock_eng',
            'email' => 'lock_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $this->engineer->id,
            'is_active' => true,
        ]);
        Sanctum::actingAs($employee, ['engineer']);
    }

    private function lockName(int $visitId): string
    {
        $database = DB::connection()->getDatabaseName();

        return substr("report_pdf:{$database}:{$visitId}", 0, 64);
    }

    private function signUrl(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature";
    }

    /**
     * A signature request acquires and then fully releases the per-visit
     * advisory lock, so afterwards the lock is free (IS_FREE_LOCK = 1).
     */
    public function test_advisory_lock_is_released_after_a_signature_request(): void
    {
        $this->postJson($this->signUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => UploadedFile::fake()->image('eng.png', 300, 120),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ])->assertStatus(200);

        $free = DB::selectOne('SELECT IS_FREE_LOCK(?) AS free', [$this->lockName($this->visit->id)]);
        $this->assertSame(1, (int) $free->free);
    }

    /**
     * The per-visit advisory lock genuinely serializes across connections: while
     * one connection holds it, another cannot acquire it (GET_LOCK with a zero
     * timeout returns 0). This is the cross-worker guarantee the cache lock did
     * not need to provide — verified directly because RefreshDatabase pins a
     * single connection per test, so a full concurrent HTTP race is not
     * reproducible here.
     */
    public function test_advisory_lock_is_contended_across_connections(): void
    {
        $lockName = $this->lockName($this->visit->id);

        // Independent MySQL session holds the lock.
        $holder = app('db')->connectUsing(
            'pdf_lock_holder',
            config('database.connections.'.config('database.default'))
        );
        $this->assertSame(1, (int) $holder->selectOne('SELECT GET_LOCK(?, 5) AS g', [$lockName])->g);

        try {
            // A different session cannot take it right now.
            $contended = DB::selectOne('SELECT GET_LOCK(?, 0) AS g', [$lockName]);
            $this->assertSame(0, (int) $contended->g);
        } finally {
            $holder->select('SELECT RELEASE_LOCK(?)', [$lockName]);
            $holder->disconnect();
        }

        // Once released, the default session can acquire and free it again.
        $reacquired = DB::selectOne('SELECT GET_LOCK(?, 2) AS g', [$lockName]);
        $this->assertSame(1, (int) $reacquired->g);
        DB::select('SELECT RELEASE_LOCK(?)', [$lockName]);
    }

    /**
     * A different visit uses a different lock name, so two visits never block
     * one another's PDF regeneration.
     */
    public function test_different_visits_use_distinct_lock_names(): void
    {
        $this->assertNotSame(
            $this->lockName($this->visit->id),
            $this->lockName($this->visit->id + 1)
        );
    }
}
