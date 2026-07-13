<?php

namespace Tests\Feature\Engineers;

use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Ticket;
use App\Services\V1\PdfReportService;
use App\Services\V1\PeriodicTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Minimal persistence-level coverage for the second canonical materials write
 * flow, PeriodicTicketService::createPeriodicTicket(). This flow shares the
 * SAME canonical helper (TicketReportForm::normalizeMaterials) as
 * TicketReportService, so only the essential persistence cases are asserted
 * here rather than the full submit matrix.
 */
class PeriodicTicketMaterialsPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private Engineer $engineer;

    private Customer $customer;

    private ProductSerial $serial;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();

        // PDF generation is an unrelated side effect; the periodic flow does
        // not attach media, so a bare mock is enough.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturn('/tmp/fake.pdf');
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
        $this->engineer = Engineer::factory()->create();

        $product = Product::create([
            'name_en' => 'Device', 'name_ar' => 'جهاز', 'description_en' => 'd', 'description_ar' => 'د',
            'price' => 100, 'is_active' => true,
        ]);
        $this->serial = ProductSerial::create([
            'product_id' => $product->id, 'serial_number' => 'SN-PERIODIC-1',
        ]);
    }

    private function create(array $additional): Ticket
    {
        return app(PeriodicTicketService::class)->createPeriodicTicket(
            $this->engineer->id,
            $this->customer->id,
            $this->serial->id,
            array_merge([
                'job_completed' => true,
                'instrument_working' => 1,
                'description' => 'Routine PPM',
                'action' => 'Completed',
                'received_by' => [],
            ], $additional)
        );
    }

    private function materialsOf(Ticket $ticket): array
    {
        return $ticket->visits()->first()->reportForm()->first()->getMaterialsSummary();
    }

    private function rawColumnOf(Ticket $ticket): ?string
    {
        return $ticket->visits()->first()->reportForm()->first()->getRawOriginal('materials_used');
    }

    public function test_periodic_persists_one_material(): void
    {
        $ticket = $this->create(['materials' => [
            ['part_no' => 'BM-1', 'manufacturing_no' => 'MN-1', 'description' => 'Filter', 'qty' => 2],
        ]]);

        $materials = $this->materialsOf($ticket);
        $this->assertCount(1, $materials);
        $this->assertSame('BM-1', $materials[0]['part_no']);
        $this->assertSame(2, $materials[0]['qty']);
    }

    public function test_periodic_persists_multiple_materials(): void
    {
        $ticket = $this->create(['materials' => [
            ['part_no' => 'BM-1', 'manufacturing_no' => 'MN-1', 'description' => 'Filter', 'qty' => 1],
            ['part_no' => 'BM-2', 'manufacturing_no' => null, 'description' => 'Seal', 'qty' => 3],
        ]]);

        $materials = $this->materialsOf($ticket);
        $this->assertCount(2, $materials);
        $this->assertSame('BM-2', $materials[1]['part_no']);
        $this->assertNull($materials[1]['manufacturing_no']);
    }

    public function test_periodic_no_materials_stores_null(): void
    {
        $ticket = $this->create([]); // no materials key

        $this->assertNull($this->rawColumnOf($ticket));
        $this->assertSame([], $this->materialsOf($ticket));
    }

    public function test_periodic_uses_canonical_keys_only(): void
    {
        $ticket = $this->create(['materials' => [
            ['part_no' => ' BM-1 ', 'manufacturing_no' => '', 'description' => ' Filter ', 'qty' => '4'],
        ]]);

        $material = $this->materialsOf($ticket)[0];
        $this->assertSame(['part_no', 'manufacturing_no', 'description', 'qty'], array_keys($material));
        $this->assertSame('BM-1', $material['part_no']);
        $this->assertNull($material['manufacturing_no']);
        $this->assertSame('Filter', $material['description']);
        $this->assertIsInt($material['qty']);
        $this->assertSame(4, $material['qty']);
        $this->assertArrayNotHasKey('mat_no', $material);
        $this->assertArrayNotHasKey('quantity', $material);
    }
}
