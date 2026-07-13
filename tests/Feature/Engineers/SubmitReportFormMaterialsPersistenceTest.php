<?php

namespace Tests\Feature\Engineers;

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
use App\Services\V1\PdfReportService;
use App\Services\V1\TicketReportService;
use App\Services\V1\TicketStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Persistence-level regression tests for the canonical materials write path in
 * TicketReportService::submitReportForm().
 *
 * The REAL service (materials mapping, normalizeMaterials, updateOrCreate,
 * Eloquent persistence) is executed. Only the two unrelated side effects are
 * isolated: PDF generation and the ticket state transition.
 */
class SubmitReportFormMaterialsPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private TicketVisit $visit;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Fake only the unrelated side effects. The PDF mock returns a real
        // temporary file so the (real) media attachment in the service works.
        $this->mock(PdfReportService::class, function ($mock) {
            $mock->shouldReceive('generateTicketReport')->andReturnUsing(function () {
                $path = tempnam(sys_get_temp_dir(), 'rpt').'.pdf';
                file_put_contents($path, '%PDF-1.4 test');

                return $path;
            });
        });
        $this->mock(TicketStateService::class, function ($mock) {
            $mock->shouldReceive('onFinishVisit')->andReturnUsing(fn ($ticket) => $ticket);
        });

        $type = OrganizationType::create([
            'name_en' => 'Client', 'name_ar' => 'عميل', 'code' => 'client', 'is_active' => true,
        ]);
        $organization = Organization::create([
            'name_en' => 'Org', 'name_ar' => 'شركة', 'type_id' => $type->id, 'role' => 'client', 'is_active' => true,
        ]);
        $customer = Customer::create([
            'organization_id' => $organization->id, 'type' => 'owner', 'is_active' => true,
        ]);
        $engineer = Engineer::factory()->create();

        $ticket = Ticket::create([
            'customer_id' => $customer->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::ACCEPT,
        ]);

        $this->visit = $ticket->visits()->create([
            'visit_no' => 1,
            'engineer_id' => $engineer->id,
            'source' => VisitSourceEnum::CLIENT_REQUEST,
            'started_at' => now(),
            'ended_at' => now(),
            'is_final' => true,
        ]);
    }

    private function service(): TicketReportService
    {
        return app(TicketReportService::class);
    }

    private function baseData(array $extra = []): array
    {
        return array_merge([
            'job_completed' => true,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING->value,
            'alarm_code' => 'E1',
            'action' => 'Work completed',
        ], $extra);
    }

    private function seedReportForm(?array $materials): void
    {
        $this->visit->reportForm()->create([
            'job_completed' => false,
            'instrument_working' => InstrumentWorkingStatusEnum::WORKING,
            'materials_used' => $materials,
        ]);
    }

    /**
     * Canonical materials read back from the persisted row through the real
     * consumer read path (getMaterialsSummary()). This is what every resource
     * and the PDF actually use; it reconstructs canonical key order regardless
     * of how the JSON storage engine ordered keys on disk.
     */
    private function persistedMaterials(): array
    {
        return $this->visit->reportForm()->first()->getMaterialsSummary();
    }

    /** Raw materials_used column value (null when cleared). */
    private function rawMaterialsColumn(): ?string
    {
        return $this->visit->reportForm()->first()->getRawOriginal('materials_used');
    }

    // ── Test 1 — absent materials preserves existing canonical materials ──────

    public function test_absent_materials_key_preserves_existing_materials(): void
    {
        $existing = [
            ['part_no' => 'BM-1001', 'manufacturing_no' => 'MN-9001', 'description' => 'Filter', 'qty' => 2],
            ['part_no' => 'BM-1002', 'manufacturing_no' => null, 'description' => 'Seal', 'qty' => 1],
        ];
        $this->seedReportForm($existing);

        // No 'materials' key in the payload.
        $this->service()->submitReportForm($this->visit, $this->baseData(['action' => 'Updated action']));

        $materials = $this->persistedMaterials();
        $this->assertCount(2, $materials);
        $this->assertSame($existing, $materials);

        // Other submitted fields were updated.
        $form = $this->visit->reportForm()->first();
        $this->assertTrue($form->job_completed);
        $this->assertSame('Updated action', $form->action);
    }

    // ── Test 2 — explicit empty array clears existing materials ───────────────

    public function test_empty_materials_array_clears_existing(): void
    {
        $this->seedReportForm([
            ['part_no' => 'BM-1', 'manufacturing_no' => 'MN-1', 'description' => 'Filter', 'qty' => 2],
        ]);

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => []]));

        // DB canonical empty representation is null.
        $this->assertNull($this->rawMaterialsColumn());
        // Model/helper/API-facing representation is an empty array.
        $this->assertSame([], $this->persistedMaterials());
    }

    // ── Test 3 — non-empty array fully replaces the previous list ─────────────

    public function test_non_empty_materials_replace_previous_list(): void
    {
        $this->seedReportForm([
            ['part_no' => 'OLD-1', 'manufacturing_no' => 'OLD-MN', 'description' => 'Old Part', 'qty' => 5],
        ]);

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => [
            ['part_no' => 'BM-2001', 'manufacturing_no' => 'MN-8001', 'description' => 'Seal', 'qty' => 1],
            ['part_no' => 'BM-2002', 'manufacturing_no' => null, 'description' => 'Filter', 'qty' => 3],
        ]]));

        $materials = $this->persistedMaterials();
        $this->assertCount(2, $materials);
        $this->assertSame('BM-2001', $materials[0]['part_no']);
        $this->assertSame('BM-2002', $materials[1]['part_no']);
        $this->assertNull($materials[1]['manufacturing_no']);
        $this->assertSame(3, $materials[1]['qty']);
        $this->assertNotContains('OLD-1', array_column($materials, 'part_no'));
    }

    // ── Test 4 — resubmitting the same materials is stable ────────────────────

    public function test_resubmitting_same_materials_is_stable(): void
    {
        $materials = [
            ['part_no' => 'BM-1', 'manufacturing_no' => 'MN-1', 'description' => 'Filter', 'qty' => 2],
            ['part_no' => 'BM-2', 'manufacturing_no' => null, 'description' => 'Seal', 'qty' => 1],
        ];

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => $materials]));
        $first = $this->persistedMaterials();

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => $materials]));
        $second = $this->persistedMaterials();

        $this->assertCount(2, $second);
        $this->assertSame($first, $second);
    }

    // ── Test 5 — explicit clear then absent stays clear ───────────────────────

    public function test_clear_then_absent_stays_clear(): void
    {
        $this->seedReportForm([
            ['part_no' => 'BM-1', 'manufacturing_no' => 'MN-1', 'description' => 'Filter', 'qty' => 2],
        ]);

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => []]));
        $this->assertNull($this->rawMaterialsColumn());
        $this->assertSame([], $this->persistedMaterials());

        // A later update without the materials key must not resurrect anything.
        $this->service()->submitReportForm($this->visit, $this->baseData(['action' => 'Second update']));
        $this->assertNull($this->rawMaterialsColumn());
        $this->assertSame([], $this->persistedMaterials());
        $this->assertSame('Second update', $this->visit->reportForm()->first()->action);
    }

    // ── Test 6 — replace after clear works ────────────────────────────────────

    public function test_replace_after_clear_works(): void
    {
        $this->seedReportForm([
            ['part_no' => 'STALE', 'manufacturing_no' => null, 'description' => 'Stale', 'qty' => 9],
        ]);

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => []]));
        $this->assertNull($this->rawMaterialsColumn());

        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => [
            ['part_no' => 'NEW-1', 'manufacturing_no' => 'MN-N1', 'description' => 'New one', 'qty' => 1],
            ['part_no' => 'NEW-2', 'manufacturing_no' => 'MN-N2', 'description' => 'New two', 'qty' => 4],
        ]]));

        $materials = $this->persistedMaterials();
        $this->assertCount(2, $materials);
        $this->assertNotContains('STALE', array_column($materials, 'part_no'));
        $this->assertSame(['part_no', 'manufacturing_no', 'description', 'qty'], array_keys($materials[0]));
    }

    // ── Canonical shape / normalization on the real write path ────────────────

    public function test_canonical_shape_and_normalization(): void
    {
        $this->service()->submitReportForm($this->visit, $this->baseData(['materials' => [
            ['part_no' => '  BM-1  ', 'manufacturing_no' => '', 'description' => ' Filter ', 'qty' => '3'],
        ]]));

        $materials = $this->persistedMaterials();
        $this->assertSame(['part_no', 'manufacturing_no', 'description', 'qty'], array_keys($materials[0]));
        $this->assertSame('BM-1', $materials[0]['part_no']);       // trimmed
        $this->assertNull($materials[0]['manufacturing_no']);      // empty string -> null
        $this->assertSame('Filter', $materials[0]['description']); // trimmed
        $this->assertIsInt($materials[0]['qty']);
        $this->assertSame(3, $materials[0]['qty']);
        $this->assertArrayNotHasKey('mat_no', $materials[0]);
        $this->assertArrayNotHasKey('quantity', $materials[0]);
    }
}
