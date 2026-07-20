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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * The rendered report must state which signatures are still outstanding, driven
 * by the stored signature roles, in both supported templates.
 */
class PendingSignatureNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private TicketVisit $visit;

    /** @var array<int, string> */
    private array $tempFiles = [];

    /** @var array<int, string> */
    private array $signatureMediaDirs = [];

    /**
     * The public disk is intentionally NOT faked: generateTicketReport() writes
     * through Storage::disk('public') but verifies via storage_path(), so the
     * two must point at the same place. Artifacts are tracked and removed in
     * tearDown instead.
     */
    protected function setUp(): void
    {
        parent::setUp();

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
        ]);

        $this->visit = $this->ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
            'ended_at' => now(),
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

        // Signature media were written to the real public disk.
        foreach ($this->signatureMediaDirs as $dir) {
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    private function addSignature(SignatureRoleEnum $role, string $name): void
    {
        $signature = TicketReportSignature::create([
            'ticket_visit_id' => $this->visit->id,
            'signed_by_role' => $role,
            'name' => $name,
            'source' => 'engineer_app',
            'signed_at' => now(),
        ]);

        $media = $signature->addMedia(UploadedFile::fake()->image('sig.png', 300, 120))
            ->toMediaCollection('signature');

        $this->signatureMediaDirs[] = dirname($media->getPath());
    }

    private function notice(): ?string
    {
        return app(PdfReportService::class)->pendingSignatureNotice($this->visit->fresh());
    }

    /**
     * Render through the given template and return the notice the view received.
     *
     * @return array{notice: ?string, rendered: bool}
     */
    private function renderWith(string $template): array
    {
        config(['reports.ticket_template' => $template]);

        $captured = ['notice' => null, 'rendered' => false];

        View::creator($template, function ($view) use (&$captured) {
            $captured['notice'] = $view->getData()['pendingSignatureNotice'] ?? null;
            $captured['rendered'] = true;
        });

        $path = app(PdfReportService::class)->generateTicketReport($this->ticket, $this->visit->fresh());
        $this->tempFiles[] = $path;

        return $captured;
    }

    // ── Notice content per signature state ───────────────────────────────────

    public function test_no_signatures_reports_both_pending(): void
    {
        $this->assertSame('Pending engineer and customer signatures', $this->notice());
    }

    public function test_engineer_signed_reports_customer_pending(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        $this->assertSame('Pending customer signature', $this->notice());
    }

    public function test_customer_signed_reports_engineer_pending(): void
    {
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        $this->assertSame('Pending engineer signature', $this->notice());
    }

    public function test_both_signed_reports_no_notice(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        $this->assertNull($this->notice());
    }

    public function test_notice_is_translated_to_arabic(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');

        app()->setLocale('ar');

        $this->assertSame('في انتظار توقيع العميل', $this->notice());
    }

    // ── Both templates receive and render the notice ─────────────────────────

    public function test_default_template_receives_the_pending_notice(): void
    {
        $captured = $this->renderWith('reports.ticket-report');

        $this->assertTrue($captured['rendered']);
        $this->assertSame('Pending engineer and customer signatures', $captured['notice']);
    }

    public function test_quality_template_receives_the_pending_notice(): void
    {
        $captured = $this->renderWith('reports.ticket-report-quality');

        $this->assertTrue($captured['rendered']);
        $this->assertSame('Pending engineer and customer signatures', $captured['notice']);
    }

    public function test_default_template_receives_no_notice_when_fully_signed(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        $captured = $this->renderWith('reports.ticket-report');

        $this->assertTrue($captured['rendered']);
        $this->assertNull($captured['notice']);
    }

    public function test_quality_template_receives_no_notice_when_fully_signed(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        $captured = $this->renderWith('reports.ticket-report-quality');

        $this->assertTrue($captured['rendered']);
        $this->assertNull($captured['notice']);
    }

    /**
     * The partial renders the notice text into the markup of both templates.
     */
    public function test_notice_text_appears_in_rendered_markup_of_both_templates(): void
    {
        foreach (['reports.ticket-report', 'reports.ticket-report-quality'] as $template) {
            $html = View::make($template, $this->viewDataFor($template))->render();

            $this->assertStringContainsString(
                'Pending engineer and customer signatures',
                $html,
                "Template {$template} did not render the pending-signature notice"
            );
        }
    }

    /**
     * The notice is absent from the markup once both roles have signed.
     */
    public function test_notice_absent_from_markup_when_fully_signed(): void
    {
        $this->addSignature(SignatureRoleEnum::ENGINEER, 'Eng. Ahmed');
        $this->addSignature(SignatureRoleEnum::CUSTOMER, 'Lab Senior');

        foreach (['reports.ticket-report', 'reports.ticket-report-quality'] as $template) {
            $html = View::make($template, $this->viewDataFor($template))->render();

            $this->assertStringNotContainsString('Pending', $html);
        }
    }

    /**
     * Capture the exact data the service builds for a template.
     *
     * @return array<string, mixed>
     */
    private function viewDataFor(string $template): array
    {
        config(['reports.ticket_template' => $template]);

        $captured = [];
        View::creator($template, function ($view) use (&$captured) {
            $captured = $view->getData();
        });

        $this->tempFiles[] = app(PdfReportService::class)
            ->generateTicketReport($this->ticket, $this->visit->fresh());

        return $captured;
    }
}
