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
use App\Services\V1\TicketStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The engineer-app endpoint serves both signature roles via `signed_by_role`:
 *
 *  - absent           → CUSTOMER (preserves pre-existing mobile payloads)
 *  - 'customer'       → CUSTOMER, rating optional
 *  - 'engineer'       → ENGINEER, rating rejected
 *
 * The customer-app endpoint remains CUSTOMER-only.
 */
class EngineerSignatureTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    private Engineer $engineer;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Isolate the two unrelated side effects of addSignature(): PDF
        // generation and the ticket state transition. The signature write path
        // itself runs for real.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'rpt').'.pdf';
                file_put_contents($path, '%PDF-1.4 test');

                return $path;
            });
        });
        $this->mock(TicketStateService::class, function ($mock) {
            $mock->shouldReceive('onSignatureAdded')->andReturnUsing(fn ($ticket) => $ticket);
            $mock->shouldReceive('onFinishVisit')->andReturnUsing(fn ($ticket) => $ticket);
        });

        $type = OrganizationType::create([
            'name_en' => 'Client', 'name_ar' => 'عميل', 'code' => 'client', 'is_active' => true,
        ]);
        $organization = Organization::create([
            'name_en' => 'Org', 'name_ar' => 'شركة', 'type_id' => $type->id, 'role' => 'client', 'is_active' => true,
        ]);
        $this->customer = Customer::create([
            'organization_id' => $organization->id, 'type' => 'owner', 'is_active' => true,
        ]);

        $this->engineer = Engineer::factory()->create(['is_active' => true]);

        $this->ticket = Ticket::create([
            'customer_id' => $this->customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::ACCEPT,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        $this->visit = $this->ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
            'ended_at' => now(),
            'is_final' => true,
        ]);

        // addSignature() requires an existing report form.
        $this->visit->reportForm()->create([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'action' => 'Work completed',
        ]);
    }

    private function actingAsEngineer(): void
    {
        $employee = Employee::create([
            'name' => 'Test Engineer',
            'username' => 'sig_test_eng',
            'email' => 'sig_test_eng@test.com',
            'password' => bcrypt('password'),
            'type' => 'engineer',
            'employable_type' => Engineer::class,
            'employable_id' => $this->engineer->id,
            'is_active' => true,
        ]);

        Sanctum::actingAs($employee, ['engineer']);
    }

    private function actingAsCustomer(): void
    {
        $employee = Employee::create([
            'name' => 'Test Customer',
            'username' => 'sig_test_cust',
            'email' => 'sig_test_cust@test.com',
            'password' => bcrypt('password'),
            'type' => 'customer',
            'employable_type' => Customer::class,
            'employable_id' => $this->customer->id,
            'is_active' => true,
        ]);

        Sanctum::actingAs($employee, ['customer']);
    }

    private function engineerAppUrl(): string
    {
        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature";
    }

    private function customerAppUrl(): string
    {
        return "/api/v1/customers/tickets/{$this->ticket->id}/visits/{$this->visit->id}/signature";
    }

    private function signatureFile(string $name = 'sig.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 300, 120);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function combinedPayload(array $extra = []): array
    {
        return array_merge([
            'customer_name' => 'Lab Senior',
            'customer_signature' => $this->signatureFile('cust.png'),
            'engineer_name' => 'Eng. Ahmed',
            'engineer_signature' => $this->signatureFile('eng.png'),
        ], $extra);
    }

    // ── Combined payload: both signatures in one request ─────────────────────

    public function test_combined_request_stores_customer_and_engineer_rows(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload())
            ->assertStatus(200);

        $this->assertSame(2, $this->visit->signatures()->count());

        $visit = $this->visit->fresh();
        $customer = $visit->getInstrumentUserSignature();
        $engineer = $visit->getEngineerSignature();

        $this->assertSame('Lab Senior', $customer->name);
        $this->assertSame(SignatureRoleEnum::CUSTOMER, $customer->signed_by_role);
        $this->assertSame('engineer_app', $customer->source);
        $this->assertNotNull($customer->getFirstMedia('signature'));

        $this->assertSame('Eng. Ahmed', $engineer->name);
        $this->assertSame(SignatureRoleEnum::ENGINEER, $engineer->signed_by_role);
        $this->assertSame('engineer_app', $engineer->source);
        $this->assertNotNull($engineer->getFirstMedia('signature'));
    }

    public function test_combined_request_assigns_rating_to_customer_only(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload([
            'rating' => 4,
            'rating_note' => 'Prompt service',
        ]))->assertStatus(200);

        $visit = $this->visit->fresh();

        $this->assertSame(4, $visit->getInstrumentUserSignature()->rating);
        $this->assertSame('Prompt service', $visit->getInstrumentUserSignature()->rating_note);
        $this->assertNull($visit->getEngineerSignature()->rating);
        $this->assertNull($visit->getEngineerSignature()->rating_note);
    }

    public function test_combined_request_works_without_rating(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload())
            ->assertStatus(200);

        $visit = $this->visit->fresh();
        $this->assertNull($visit->getInstrumentUserSignature()->rating);
        $this->assertNull($visit->getEngineerSignature()->rating);
    }

    public function test_combined_request_accepts_a_single_complete_pair(): void
    {
        $this->actingAsEngineer();

        // Only the customer pair supplied: a complete pair is accepted as a
        // combined submission (it must not fall back to legacy mode), recording
        // the customer signature and no engineer signature.
        $this->postJson($this->engineerAppUrl(), [
            'customer_name' => 'Lab Senior',
            'customer_signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::CUSTOMER));
        $this->assertFalse($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));
    }

    public function test_combined_request_rejects_invalid_engineer_mime(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload([
            'engineer_signature' => UploadedFile::fake()->create('sig.pdf', 10, 'application/pdf'),
        ]))->assertStatus(422)->assertJsonValidationErrors('engineer_signature');

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    public function test_combined_request_prohibits_legacy_keys(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload([
            'signed_by_role' => 'engineer',
        ]))->assertStatus(422)->assertJsonValidationErrors('signed_by_role');
    }

    // ── Combined payload: no partial saves on conflict ───────────────────────

    public function test_combined_request_conflicts_when_customer_already_signed(): void
    {
        $this->actingAsEngineer();

        // Pre-existing customer signature via the legacy payload.
        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload())
            ->assertStatus(409);

        // The engineer signature must NOT have been written.
        $this->assertSame(1, $this->visit->signatures()->count());
        $this->assertNull($this->visit->fresh()->getEngineerSignature());
    }

    public function test_combined_request_conflicts_when_engineer_already_signed(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'engineer',
        ])->assertStatus(200);

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload())
            ->assertStatus(409);

        // The customer signature must NOT have been written.
        $this->assertSame(1, $this->visit->signatures()->count());
        $this->assertNull($this->visit->fresh()->getInstrumentUserSignature());
    }

    public function test_repeating_a_combined_request_returns_conflict(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), $this->combinedPayload())->assertStatus(200);
        $this->postJson($this->engineerAppUrl(), $this->combinedPayload())->assertStatus(409);

        $this->assertSame(2, $this->visit->signatures()->count());
    }

    // ── Role resolution on the engineer-app endpoint ─────────────────────────

    public function test_absent_signed_by_role_stores_customer(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
            'rating' => 5,
            'rating_note' => 'Great service',
        ])->assertStatus(200);

        $signature = $this->visit->signatures()->first();
        $this->assertSame(SignatureRoleEnum::CUSTOMER, $signature->signed_by_role);
        $this->assertSame('engineer_app', $signature->source);
        $this->assertSame(5, $signature->rating);
        $this->assertSame('Great service', $signature->rating_note);
        $this->assertNotNull($signature->getFirstMedia('signature'));
    }

    public function test_absent_signed_by_role_works_without_rating(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $signature = $this->visit->signatures()->first();
        $this->assertSame(SignatureRoleEnum::CUSTOMER, $signature->signed_by_role);
        $this->assertNull($signature->rating);
    }

    public function test_explicit_customer_role_stores_customer(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'customer',
        ])->assertStatus(200);

        $this->assertSame(
            SignatureRoleEnum::CUSTOMER,
            $this->visit->signatures()->first()->signed_by_role
        );
    }

    public function test_customer_role_accepts_optional_rating(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'customer',
            'rating' => 3,
            'rating_note' => 'Fine',
        ])->assertStatus(200);

        $signature = $this->visit->signatures()->first();
        $this->assertSame(3, $signature->rating);
        $this->assertSame('Fine', $signature->rating_note);
    }

    public function test_engineer_role_stores_engineer(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'engineer',
        ])->assertStatus(200);

        $signature = $this->visit->signatures()->first();
        $this->assertSame(SignatureRoleEnum::ENGINEER, $signature->signed_by_role);
        $this->assertSame('Eng. Ahmed', $signature->name);
        $this->assertSame('engineer_app', $signature->source);
        $this->assertNull($signature->rating);
        $this->assertNull($signature->rating_note);
        $this->assertNotNull($signature->getFirstMedia('signature'));
    }

    public function test_engineer_role_rejects_rating(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'engineer',
            'rating' => 5,
        ])->assertStatus(422)->assertJsonValidationErrors('rating');

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    public function test_engineer_role_rejects_rating_note(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'engineer',
            'rating_note' => 'Nice',
        ])->assertStatus(422)->assertJsonValidationErrors('rating_note');
    }

    public function test_unknown_signed_by_role_is_rejected(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Someone',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'admin',
        ])->assertStatus(422)->assertJsonValidationErrors('signed_by_role');

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    public function test_engineer_app_rejects_invalid_mime(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => UploadedFile::fake()->create('sig.pdf', 10, 'application/pdf'),
            'signed_by_role' => 'engineer',
        ])->assertStatus(422)->assertJsonValidationErrors('signature');

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    public function test_engineer_app_requires_name_and_file(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'signature']);
    }

    // ── Customer-app endpoint ────────────────────────────────────────────────

    public function test_customer_app_stores_customer_role(): void
    {
        $this->actingAsCustomer();

        $this->postJson($this->customerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
            'rating' => 5,
        ])->assertStatus(200);

        $signature = $this->visit->signatures()->first();
        $this->assertSame(SignatureRoleEnum::CUSTOMER, $signature->signed_by_role);
        $this->assertSame('client_app', $signature->source);
        $this->assertSame(5, $signature->rating);
    }

    public function test_customer_app_works_without_rating(): void
    {
        $this->actingAsCustomer();

        $this->postJson($this->customerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $signature = $this->visit->signatures()->first();
        $this->assertSame(SignatureRoleEnum::CUSTOMER, $signature->signed_by_role);
        $this->assertNull($signature->rating);
    }

    public function test_customer_app_prohibits_signed_by_role(): void
    {
        $this->actingAsCustomer();

        $this->postJson($this->customerAppUrl(), [
            'name' => 'Someone',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'engineer',
        ])->assertStatus(422)->assertJsonValidationErrors('signed_by_role');

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    // ── Coexistence and duplicates ───────────────────────────────────────────

    public function test_both_roles_coexist_via_the_same_engineer_endpoint(): void
    {
        $this->actingAsEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile('cust.png'),
            'signed_by_role' => 'customer',
            'rating' => 4,
        ])->assertStatus(200);

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile('eng.png'),
            'signed_by_role' => 'engineer',
        ])->assertStatus(200);

        $this->assertSame(2, $this->visit->signatures()->count());

        $visit = $this->visit->fresh();
        $this->assertSame('Lab Senior', $visit->getInstrumentUserSignature()->name);
        $this->assertSame('Eng. Ahmed', $visit->getEngineerSignature()->name);
        $this->assertSame(4, $visit->getInstrumentUserSignature()->rating);
        $this->assertNull($visit->getEngineerSignature()->rating);
    }

    public function test_duplicate_customer_signature_returns_conflict(): void
    {
        $this->actingAsEngineer();

        $payload = fn () => [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'customer',
        ];

        $this->postJson($this->engineerAppUrl(), $payload())->assertStatus(200);
        $this->postJson($this->engineerAppUrl(), $payload())->assertStatus(409);

        $this->assertSame(1, $this->visit->signatures()->count());
    }

    public function test_duplicate_engineer_signature_returns_conflict(): void
    {
        $this->actingAsEngineer();

        $payload = fn () => [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile(),
            'signed_by_role' => 'engineer',
        ];

        $this->postJson($this->engineerAppUrl(), $payload())->assertStatus(200);
        $this->postJson($this->engineerAppUrl(), $payload())->assertStatus(409);

        $this->assertSame(1, $this->visit->signatures()->count());
    }

    // ── The removed endpoint must not come back ──────────────────────────────

    public function test_no_dedicated_engineer_signature_route_exists(): void
    {
        $matches = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'engineer-signature'));

        $this->assertCount(0, $matches, 'The /engineer-signature endpoint must not exist.');
    }
}
