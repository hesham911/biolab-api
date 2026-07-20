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
 * The ticket only leaves need_signature once BOTH the engineer and the customer
 * have signed. TicketStateService is deliberately NOT mocked here — these tests
 * exist to verify the real status decision.
 */
class SignatureCompletionMatrixTest extends TestCase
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

        // Only the PDF render is stubbed (for speed); it still returns a real,
        // valid PDF file so the failure-safe replacement flow runs for real.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'rpt').'.pdf';
                file_put_contents($path, '%PDF-1.4 test');

                return $path;
            });
            $mock->shouldReceive('pendingSignatureNotice')->andReturn(null);
        });

        $this->customer = $this->makeCustomer('Org A');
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

        $this->makeReportForm(true);
    }

    private function makeCustomer(string $orgName): Customer
    {
        $type = OrganizationType::firstOrCreate(
            ['code' => 'client'],
            ['name_en' => 'Client', 'name_ar' => 'عميل', 'is_active' => true]
        );

        $organization = Organization::create([
            'name_en' => $orgName,
            'name_ar' => $orgName,
            'type_id' => $type->id,
            'role' => 'client',
            'is_active' => true,
        ]);

        return Customer::create([
            'organization_id' => $organization->id,
            'type' => 'owner',
            'is_active' => true,
        ]);
    }

    private function makeReportForm(bool $jobCompleted): void
    {
        $this->visit->reportForm()->updateOrCreate(
            ['ticket_visit_id' => $this->visit->id],
            [
                'job_completed' => $jobCompleted,
                'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
                'action' => 'Work completed',
            ]
        );
    }

    private function actingAsAssignedEngineer(): Employee
    {
        return $this->actingAsEngineer($this->engineer, 'assigned_eng');
    }

    private function actingAsEngineer(Engineer $engineer, string $slug): Employee
    {
        // firstOrCreate so a test may re-authenticate as the same actor more
        // than once (e.g. sign as engineer, then submit the customer signature).
        $employee = Employee::firstOrCreate(
            ['username' => $slug],
            [
                'name' => 'Eng '.$slug,
                'email' => $slug.'@test.com',
                'password' => bcrypt('password'),
                'type' => 'engineer',
                'employable_type' => Engineer::class,
                'employable_id' => $engineer->id,
                'is_active' => true,
            ]
        );

        Sanctum::actingAs($employee, ['engineer']);

        return $employee;
    }

    private function actingAsCustomer(Customer $customer, string $slug): Employee
    {
        $employee = Employee::firstOrCreate(
            ['username' => $slug],
            [
                'name' => 'Cust '.$slug,
                'email' => $slug.'@test.com',
                'password' => bcrypt('password'),
                'type' => 'customer',
                'employable_type' => Customer::class,
                'employable_id' => $customer->id,
                'is_active' => true,
            ]
        );

        Sanctum::actingAs($employee, ['customer']);

        return $employee;
    }

    private function engineerAppUrl(?TicketVisit $visit = null): string
    {
        $visit ??= $this->visit;

        return "/api/v1/engineers/tickets/{$this->ticket->id}/visits/{$visit->id}/signature";
    }

    private function customerAppUrl(?TicketVisit $visit = null): string
    {
        $visit ??= $this->visit;

        return "/api/v1/customers/tickets/{$this->ticket->id}/visits/{$visit->id}/signature";
    }

    private function signatureFile(string $name = 'sig.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 300, 120);
    }

    private function signAsEngineer(): \Illuminate\Testing\TestResponse
    {
        $this->actingAsAssignedEngineer();

        return $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile('eng.png'),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ]);
    }

    private function signAsCustomerViaEngineerApp(): \Illuminate\Testing\TestResponse
    {
        $this->actingAsAssignedEngineer();

        return $this->postJson($this->engineerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile('cust.png'),
            'signed_by_role' => SignatureRoleEnum::CUSTOMER->value,
        ]);
    }

    // ── Status matrix ────────────────────────────────────────────────────────

    public function test_no_signatures_leaves_ticket_in_need_signature(): void
    {
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $this->ticket->fresh()->status);
        $this->assertNull($this->ticket->fresh()->completed_at);
    }

    public function test_engineer_signature_only_keeps_need_signature(): void
    {
        $this->signAsEngineer()->assertStatus(200);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $ticket->status);
        $this->assertNull($ticket->completed_at);
        $this->assertNull($this->visit->fresh()->ended_at);
    }

    public function test_customer_signature_only_keeps_need_signature(): void
    {
        $this->actingAsCustomer($this->customer, 'cust_only');

        $this->postJson($this->customerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $ticket->status);
        $this->assertNull($ticket->completed_at);
    }

    public function test_engineer_then_customer_completes_the_ticket(): void
    {
        $this->signAsEngineer()->assertStatus(200);
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $this->ticket->fresh()->status);
        $this->assertNull($this->ticket->fresh()->completed_at);

        $this->signAsCustomerViaEngineerApp()->assertStatus(200);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatusEnum::COMPLETE, $ticket->status);
        $this->assertNotNull($ticket->completed_at);
        $this->assertNotNull($this->visit->fresh()->ended_at);
    }

    public function test_customer_then_engineer_completes_the_ticket(): void
    {
        $this->actingAsCustomer($this->customer, 'cust_first');
        $this->postJson($this->customerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $this->ticket->fresh()->status);

        $this->signAsEngineer()->assertStatus(200);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatusEnum::COMPLETE, $ticket->status);
        $this->assertNotNull($ticket->completed_at);
    }

    public function test_combined_request_completes_the_ticket(): void
    {
        $this->actingAsAssignedEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'customer_name' => 'Lab Senior',
            'customer_signature' => $this->signatureFile('cust.png'),
            'engineer_name' => 'Eng. Ahmed',
            'engineer_signature' => $this->signatureFile('eng.png'),
        ])->assertStatus(200);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatusEnum::COMPLETE, $ticket->status);
        $this->assertNotNull($ticket->completed_at);
    }

    /**
     * The combined payload treats the customer half as optional, so an
     * engineer-only combined submission must record just the engineer and leave
     * the ticket awaiting the customer.
     */
    public function test_combined_payload_without_customer_signature_records_engineer_only(): void
    {
        $this->actingAsAssignedEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'engineer_name' => 'Eng. Ahmed',
            'engineer_signature' => $this->signatureFile('eng.png'),
        ])->assertStatus(200);

        $visit = $this->visit->fresh();
        $this->assertTrue($visit->hasSignatureFor(SignatureRoleEnum::ENGINEER));
        $this->assertFalse($visit->hasSignatureFor(SignatureRoleEnum::CUSTOMER));
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $this->ticket->fresh()->status);
    }

    public function test_both_signatures_with_job_not_completed_marks_incomplete(): void
    {
        $this->makeReportForm(false);

        $this->signAsEngineer()->assertStatus(200);
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $this->ticket->fresh()->status);

        $this->signAsCustomerViaEngineerApp()->assertStatus(200);

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatusEnum::INCOMPLETE, $ticket->status);
        $this->assertFalse((bool) $this->visit->fresh()->is_final);
    }

    public function test_completed_at_is_only_set_by_the_second_signature(): void
    {
        $this->signAsEngineer()->assertStatus(200);
        $this->assertNull($this->ticket->fresh()->completed_at);

        $this->signAsCustomerViaEngineerApp()->assertStatus(200);
        $this->assertNotNull($this->ticket->fresh()->completed_at);
    }

    public function test_has_all_signatures_requires_both_roles(): void
    {
        $visit = $this->visit->fresh();
        $this->assertFalse($visit->hasAllSignatures());

        $this->signAsEngineer()->assertStatus(200);
        $this->assertFalse($this->visit->fresh()->hasAllSignatures());

        $this->signAsCustomerViaEngineerApp()->assertStatus(200);
        $this->assertTrue($this->visit->fresh()->hasAllSignatures());
    }

    // ── Authorization ────────────────────────────────────────────────────────

    public function test_unassigned_engineer_cannot_sign(): void
    {
        $other = Engineer::factory()->create(['is_active' => true]);
        $this->actingAsEngineer($other, 'other_eng');

        $this->postJson($this->engineerAppUrl(), [
            'name' => 'Eng. Intruder',
            'signature' => $this->signatureFile(),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ])
            ->assertStatus(403)
            ->assertJson(['message' => 'Only the assigned engineer can submit signatures for this ticket.']);

        // Authorization failure must not create a signature or regenerate a PDF.
        $this->assertSame(0, $this->visit->signatures()->count());
        $this->assertNull($this->visit->fresh()->getFirstMedia('report_pdf'));
    }

    public function test_unassigned_engineer_receives_the_localized_arabic_403(): void
    {
        $other = Engineer::factory()->create(['is_active' => true]);
        $this->actingAsEngineer($other, 'other_eng_ar');

        $this->withHeader('Accept-Language', 'ar')
            ->postJson($this->engineerAppUrl(), [
                'name' => 'Eng. Intruder',
                'signature' => $this->signatureFile(),
                'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
            ])
            ->assertStatus(403)
            ->assertJson(['message' => 'يمكن للمهندس المكلّف بهذه التذكرة فقط إضافة التوقيعات.']);

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    public function test_assigned_engineer_can_submit_engineer_signature(): void
    {
        $this->signAsEngineer()->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));
    }

    public function test_assigned_engineer_can_submit_customer_signature_from_their_device(): void
    {
        $this->signAsCustomerViaEngineerApp()->assertStatus(200);

        $signature = $this->visit->fresh()->getInstrumentUserSignature();
        $this->assertNotNull($signature);
        $this->assertSame('engineer_app', $signature->source);
    }

    public function test_assigned_engineer_can_submit_both_signatures_together(): void
    {
        $this->actingAsAssignedEngineer();

        $this->postJson($this->engineerAppUrl(), [
            'customer_name' => 'Lab Senior',
            'customer_signature' => $this->signatureFile('cust.png'),
            'engineer_name' => 'Eng. Ahmed',
            'engineer_signature' => $this->signatureFile('eng.png'),
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasAllSignatures());
    }

    public function test_customer_from_another_organization_cannot_sign(): void
    {
        $stranger = $this->makeCustomer('Org B');
        $this->actingAsCustomer($stranger, 'stranger');

        $this->postJson($this->customerAppUrl(), [
            'name' => 'Impostor',
            'signature' => $this->signatureFile(),
        ])
            ->assertStatus(403)
            ->assertJson(['message' => 'This ticket does not belong to your customer account.']);

        $this->assertSame(0, $this->visit->signatures()->count());
        $this->assertNull($this->visit->fresh()->getFirstMedia('report_pdf'));
    }

    public function test_customer_from_another_organization_receives_the_localized_arabic_403(): void
    {
        $stranger = $this->makeCustomer('Org C');
        $this->actingAsCustomer($stranger, 'stranger_ar');

        $this->withHeader('Accept-Language', 'ar')
            ->postJson($this->customerAppUrl(), [
                'name' => 'Impostor',
                'signature' => $this->signatureFile(),
            ])
            ->assertStatus(403)
            ->assertJson(['message' => 'هذه التذكرة غير تابعة لحساب العميل الخاص بك.']);

        $this->assertSame(0, $this->visit->signatures()->count());
    }

    public function test_owning_customer_can_sign(): void
    {
        $this->actingAsCustomer($this->customer, 'owner_cust');

        $this->postJson($this->customerAppUrl(), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::CUSTOMER));
    }

    public function test_visit_from_another_ticket_is_rejected(): void
    {
        $otherTicket = Ticket::create([
            'customer_id' => $this->customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        $foreignVisit = $otherTicket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);

        $this->actingAsAssignedEngineer();

        // Route ticket + foreign visit: explicit 422 relationship rejection.
        $this->postJson($this->engineerAppUrl($foreignVisit), [
            'name' => 'Eng. Ahmed',
            'signature' => $this->signatureFile(),
            'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
        ])
            ->assertStatus(422)
            ->assertJson(['message' => 'The selected visit does not belong to this ticket.']);

        // Nothing changed: no signature, no PDF, ticket still need_signature.
        $this->assertSame(0, $foreignVisit->signatures()->count());
        $this->assertNull($foreignVisit->fresh()->getFirstMedia('report_pdf'));
        $this->assertSame(TicketStatusEnum::NEED_SIGNATURE, $otherTicket->fresh()->status);
        $this->assertNull($foreignVisit->fresh()->ended_at);
    }

    public function test_visit_ticket_mismatch_returns_localized_arabic_422(): void
    {
        $otherTicket = Ticket::create([
            'customer_id' => $this->customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        $foreignVisit = $otherTicket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);

        $this->actingAsAssignedEngineer();

        $this->withHeader('Accept-Language', 'ar')
            ->postJson($this->engineerAppUrl($foreignVisit), [
                'name' => 'Eng. Ahmed',
                'signature' => $this->signatureFile(),
                'signed_by_role' => SignatureRoleEnum::ENGINEER->value,
            ])
            ->assertStatus(422)
            ->assertJson(['message' => 'الزيارة المحددة غير مرتبطة بهذه التذكرة.']);

        $this->assertSame(0, $foreignVisit->signatures()->count());
    }

    public function test_customer_endpoint_rejects_visit_from_another_ticket(): void
    {
        $otherTicket = Ticket::create([
            'customer_id' => $this->customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::NEED_SIGNATURE,
            'assigned_engineer_id' => $this->engineer->id,
        ]);

        $foreignVisit = $otherTicket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $this->engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
        ]);

        $this->actingAsCustomer($this->customer, 'scoped_cust');

        $this->postJson($this->customerAppUrl($foreignVisit), [
            'name' => 'Lab Senior',
            'signature' => $this->signatureFile(),
        ])
            ->assertStatus(422)
            ->assertJson(['message' => 'The selected visit does not belong to this ticket.']);

        $this->assertSame(0, $foreignVisit->signatures()->count());
    }

    public function test_visit_belonging_to_the_route_ticket_is_accepted(): void
    {
        // The happy path for the relationship check: matching pair succeeds.
        $this->signAsEngineer()->assertStatus(200);

        $this->assertTrue($this->visit->fresh()->hasSignatureFor(SignatureRoleEnum::ENGINEER));
    }

    // ── Duplicate / race handling ────────────────────────────────────────────

    public function test_duplicate_same_role_submission_conflicts_without_a_server_error(): void
    {
        $this->signAsEngineer()->assertStatus(200);

        $response = $this->signAsEngineer();

        $response->assertStatus(409);
        $this->assertSame(1, $this->visit->signatures()->count());
    }
}
