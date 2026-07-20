<?php

namespace Tests\Feature\Engineers;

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
 * The engineer combined payload treats each signer as a name + file pair:
 * either pair may be omitted, but a half-filled pair is rejected, and at least
 * one complete pair is required. The legacy single-signature payload is
 * unchanged.
 */
class SignaturePairValidationTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Only the PDF render is stubbed; it returns a real valid PDF so the
        // failure-safe replacement flow runs for real on the success paths.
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

        $employee = Employee::create([
            'name' => 'Assigned Engineer',
            'username' => 'pair_eng',
            'email' => 'pair_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $this->engineer->id,
            'is_active' => true,
        ]);
        Sanctum::actingAs($employee, ['engineer']);
    }

    private function url(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature";
    }

    private function file(string $name = 'sig.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 300, 120);
    }

    // ── Success paths ────────────────────────────────────────────────────────

    public function test_engineer_pair_only_succeeds(): void
    {
        $this->postJson($this->url(), [
            'engineer_name' => 'Eng. Ahmed',
            'engineer_signature' => $this->file('eng.png'),
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));
        $this->assertFalse($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::CUSTOMER));
    }

    public function test_customer_pair_only_succeeds(): void
    {
        $this->postJson($this->url(), [
            'customer_name' => 'Lab Senior',
            'customer_signature' => $this->file('cust.png'),
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::CUSTOMER));
        $this->assertFalse($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));
    }

    public function test_both_pairs_succeed(): void
    {
        $this->postJson($this->url(), [
            'engineer_name' => 'Eng. Ahmed',
            'engineer_signature' => $this->file('eng.png'),
            'customer_name' => 'Lab Senior',
            'customer_signature' => $this->file('cust.png'),
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasAllSignatures());
    }

    // ── Half-filled pairs are rejected ───────────────────────────────────────

    public function test_engineer_name_without_file_returns_422(): void
    {
        $this->postJson($this->url(), [
            'engineer_name' => 'Eng. Ahmed',
        ])->assertStatus(422)->assertJsonValidationErrors('engineer_signature');

        $this->assertNothingPersisted();
    }

    public function test_engineer_file_without_name_returns_422(): void
    {
        $this->postJson($this->url(), [
            'engineer_signature' => $this->file('eng.png'),
        ])->assertStatus(422)->assertJsonValidationErrors('engineer_name');

        $this->assertNothingPersisted();
    }

    public function test_customer_name_without_file_returns_422(): void
    {
        $this->postJson($this->url(), [
            'customer_name' => 'Lab Senior',
        ])->assertStatus(422)->assertJsonValidationErrors('customer_signature');

        $this->assertNothingPersisted();
    }

    public function test_customer_file_without_name_returns_422(): void
    {
        $this->postJson($this->url(), [
            'customer_signature' => $this->file('cust.png'),
        ])->assertStatus(422)->assertJsonValidationErrors('customer_name');

        $this->assertNothingPersisted();
    }

    public function test_no_complete_pair_returns_422(): void
    {
        // Both names, neither file: no complete pair.
        $this->postJson($this->url(), [
            'engineer_name' => 'Eng. Ahmed',
            'customer_name' => 'Lab Senior',
        ])->assertStatus(422);

        $this->assertNothingPersisted();
    }

    public function test_completely_empty_payload_returns_422(): void
    {
        // No combined keys at all falls to the legacy shape, which requires a
        // name and signature.
        $this->postJson($this->url(), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'signature']);

        $this->assertNothingPersisted();
    }

    // ── Legacy single-signature payload still works ──────────────────────────

    public function test_legacy_single_payload_still_succeeds(): void
    {
        $this->postJson($this->url(), [
            'name' => 'Lab Senior',
            'signature' => $this->file(),
        ])->assertStatus(200);

        // Legacy default role is customer.
        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::CUSTOMER));
    }

    public function test_legacy_engineer_role_still_succeeds(): void
    {
        $this->postJson($this->url(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->file(),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));
    }

    private function assertNothingPersisted(): void
    {
        $this->assertSame(0, $this->visit->signatures()->count());
        $this->assertNull($this->visit->fresh()->getFirstMedia('report_pdf'));
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $this->ticket->fresh()->status);
    }
}
