<?php

namespace Tests\Feature\Reports;

use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Ticket;
use App\Services\V1\Media\TicketAttachmentNaming;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ticket PDF attachments are routed to the same flat `reports/` directory as
 * report PDFs, where Spatie deletes files by basename. Uploads must therefore
 * be stored under unique file names, or two attachments sharing a client file
 * name share one physical file.
 */
class TicketAttachmentCollisionTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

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
    }

    private function makeTicket(): Ticket
    {
        return Ticket::create([
            'customer_id' => $this->customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::REQUESTED,
        ]);
    }

    private function pdfUpload(string $clientName, string $marker): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'att').'.pdf';
        file_put_contents($path, '%PDF-1.4 '.$marker."\n%%EOF");

        return new UploadedFile($path, $clientName, 'application/pdf', null, true);
    }

    /**
     * Attaching the way the customer ticket endpoint does: two tickets, the
     * same client file name, distinct physical files.
     */
    private function attach(Ticket $ticket, UploadedFile $file)
    {
        return $ticket->addMedia($file)
            ->usingName(TicketAttachmentNaming::displayName($file))
            ->usingFileName(TicketAttachmentNaming::uniqueFileName($file))
            ->toMediaCollection('attachments');
    }

    public function test_same_client_file_name_produces_distinct_physical_files(): void
    {
        $a = $this->attach($this->makeTicket(), $this->pdfUpload('report.pdf', 'A'));
        $b = $this->attach($this->makeTicket(), $this->pdfUpload('report.pdf', 'B'));

        $this->assertNotSame($a->getPathRelativeToRoot(), $b->getPathRelativeToRoot());

        $a->delete();

        Storage::disk('public')->assertMissing($a->getPathRelativeToRoot());
        Storage::disk('public')->assertExists($b->getPathRelativeToRoot());
        $this->assertStringContainsString('B', Storage::disk('public')->get($b->getPathRelativeToRoot()));
    }

    public function test_client_display_name_is_preserved(): void
    {
        $media = $this->attach($this->makeTicket(), $this->pdfUpload('Service Report 2024.pdf', 'A'));

        $this->assertSame('Service Report 2024', $media->name);
        $this->assertStringEndsWith('.pdf', $media->file_name);
        $this->assertStringStartsWith('service-report-2024-', $media->file_name);
    }

    /**
     * An attachment can no longer be named so that it lands on a stored
     * report's file.
     */
    public function test_attachment_cannot_target_a_report_file_name(): void
    {
        $media = $this->attach($this->makeTicket(), $this->pdfUpload('ticket_3600_visit_1.pdf', 'HOSTILE'));

        $this->assertNotSame('reports/ticket_3600_visit_1.pdf', $media->getPathRelativeToRoot());
        $this->assertNotSame('ticket_3600_visit_1.pdf', $media->file_name);
    }

    public function test_unique_file_name_keeps_the_extension_and_is_unique(): void
    {
        $names = [];

        for ($i = 0; $i < 25; $i++) {
            $names[] = TicketAttachmentNaming::uniqueFileName($this->pdfUpload('report.pdf', 'X'));
        }

        $this->assertCount(25, array_unique($names));

        foreach ($names as $name) {
            $this->assertStringEndsWith('.pdf', $name);
        }
    }
}
