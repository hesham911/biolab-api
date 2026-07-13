<?php

namespace Tests\Unit;

use App\Models\TicketReportForm;
use Tests\TestCase;

class TicketReportFormTest extends TestCase
{
    /**
     * materials_used null returns an empty array (no scalar fallback).
     */
    public function test_materials_summary_is_empty_when_no_materials(): void
    {
        $form = new TicketReportForm;
        $form->materials_used = null;

        $this->assertSame([], $form->getMaterialsSummary());
    }

    /**
     * Canonical array is returned normalized, including manufacturing_no.
     */
    public function test_materials_summary_returns_canonical_array(): void
    {
        $form = new TicketReportForm;
        $form->materials_used = [
            ['part_no' => 'BM-1001', 'manufacturing_no' => 'MN-9001', 'description' => 'Filter', 'qty' => 2],
            ['part_no' => 'BM-1002', 'manufacturing_no' => 'MN-9002', 'description' => 'Seal', 'qty' => 1],
        ];

        $materials = $form->getMaterialsSummary();

        $this->assertCount(2, $materials);
        $this->assertSame(['part_no', 'manufacturing_no', 'description', 'qty'], array_keys($materials[0]));
        $this->assertSame('BM-1001', $materials[0]['part_no']);
        $this->assertSame('MN-9001', $materials[0]['manufacturing_no']);
        $this->assertSame(2, $materials[0]['qty']);
    }

    /**
     * normalizeMaterials trims strings, nulls empties, casts qty to int>=1,
     * and drops fully-empty rows.
     */
    public function test_normalize_materials_cleans_values(): void
    {
        $normalized = TicketReportForm::normalizeMaterials([
            ['part_no' => '  BM-1  ', 'manufacturing_no' => '', 'description' => ' Filter ', 'qty' => '3'],
            ['part_no' => null, 'manufacturing_no' => null, 'description' => '', 'qty' => 5], // empty row -> dropped
            ['part_no' => 'BM-2', 'description' => 'Seal', 'qty' => 0], // qty floored to 1
        ]);

        $this->assertCount(2, $normalized);
        $this->assertSame('BM-1', $normalized[0]['part_no']);
        $this->assertNull($normalized[0]['manufacturing_no']);
        $this->assertSame('Filter', $normalized[0]['description']);
        $this->assertSame(3, $normalized[0]['qty']);
        $this->assertSame('BM-2', $normalized[1]['part_no']);
        $this->assertNull($normalized[1]['manufacturing_no']);
        $this->assertSame(1, $normalized[1]['qty']);
    }

    /**
     * No merge of scalar fields: only materials_used is read.
     */
    public function test_no_scalar_fallback(): void
    {
        $form = new TicketReportForm;
        $form->materials_used = [
            ['part_no' => 'ONLY-JSON', 'manufacturing_no' => null, 'description' => 'Part', 'qty' => 1],
        ];

        $materials = $form->getMaterialsSummary();

        $this->assertCount(1, $materials);
        $this->assertSame('ONLY-JSON', $materials[0]['part_no']);
    }

    /**
     * Non-numeric quantity defaults to 1.
     */
    public function test_non_numeric_qty_defaults_to_one(): void
    {
        $normalized = TicketReportForm::normalizeMaterials([
            ['part_no' => 'X', 'description' => 'Y', 'qty' => 'abc'],
        ]);

        $this->assertSame(1, $normalized[0]['qty']);
    }
}
