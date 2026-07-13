<?php

namespace Tests\Unit;

use App\Services\LegacyImport\LegacyMaterialClassifier;
use Tests\TestCase;

class LegacyMaterialClassifierTest extends TestCase
{
    private function classifier(): LegacyMaterialClassifier
    {
        return new LegacyMaterialClassifier;
    }

    public function test_matno_row_becomes_material(): void
    {
        $m = $this->classifier()->toMaterial([
            'id' => 999001, 'matNO' => '04793196001', 'description' => 'Cooling Assembly', 'qty' => 1,
        ]);

        $this->assertNotNull($m);
        $this->assertSame('04793196001', $m['part_no']);
        $this->assertNull($m['manufacturing_no']);
        $this->assertSame('Cooling Assembly', $m['description']);
        $this->assertSame(1, $m['qty']);
    }

    public function test_description_plus_qty_row_becomes_material(): void
    {
        $m = $this->classifier()->toMaterial([
            'id' => 999002, 'matNO' => '', 'description' => 'Pump tube', 'qty' => 2,
        ]);

        $this->assertNotNull($m);
        $this->assertNull($m['part_no']);
        $this->assertSame('Pump tube', $m['description']);
        $this->assertSame(2, $m['qty']);
    }

    public function test_qty_only_row_is_not_material(): void
    {
        $m = $this->classifier()->toMaterial([
            'id' => 999003, 'matNO' => '', 'description' => '', 'qty' => 5,
        ]);

        $this->assertNull($m);
    }

    public function test_empty_row_is_not_material(): void
    {
        $this->assertNull($this->classifier()->toMaterial([
            'id' => 999004, 'matNO' => '', 'description' => '', 'qty' => 0,
        ]));
    }

    public function test_ambiguous_material_override_is_material(): void
    {
        // id 260 = "Filter" (qty 0) -> forced MATERIAL by config override
        $m = $this->classifier()->toMaterial([
            'id' => 260, 'matNO' => '', 'description' => 'Filter', 'qty' => 0,
        ]);

        $this->assertNotNull($m);
        $this->assertSame('Filter', $m['description']);
        $this->assertSame(1, $m['qty']); // zero qty normalised to 1
    }

    public function test_ambiguous_not_material_override_is_excluded(): void
    {
        // id 94 = "No Cuvett in buffer slot" -> forced NOT_MATERIAL
        $this->assertNull($this->classifier()->toMaterial([
            'id' => 94, 'matNO' => '', 'description' => 'No Cuvett in buffer slot', 'qty' => 0,
        ]));
    }

    public function test_junk_row_is_excluded_despite_matno(): void
    {
        // id 228 = matNO "teeest", qty 800855 -> forced NOT_MATERIAL (junk)
        $this->assertNull($this->classifier()->toMaterial([
            'id' => 228, 'matNO' => 'teeest', 'description' => 'teeest', 'qty' => 800855,
        ]));
    }

    public function test_zero_qty_with_valid_matno_becomes_qty_one(): void
    {
        $m = $this->classifier()->toMaterial([
            'id' => 999005, 'matNO' => '11708929001', 'description' => 'filter Cap', 'qty' => 0,
        ]);

        $this->assertSame(1, $m['qty']);
    }

    public function test_non_integer_qty_is_rounded(): void
    {
        $m = $this->classifier()->toMaterial([
            'id' => 999006, 'matNO' => '28100691001', 'description' => 'x', 'qty' => 3.3,
        ]);

        $this->assertSame(3, $m['qty']);
    }

    public function test_multiple_distinct_rows_produce_multiple_materials(): void
    {
        $materials = $this->classifier()->materialsFromRows([
            ['id' => 999010, 'matNO' => 'BM-1', 'description' => 'Filter', 'qty' => 1],
            ['id' => 999011, 'matNO' => 'BM-2', 'description' => 'Seal', 'qty' => 2],
        ]);

        $this->assertCount(2, $materials);
    }

    public function test_identical_duplicate_rows_are_collapsed(): void
    {
        $materials = $this->classifier()->materialsFromRows([
            ['id' => 999020, 'matNO' => 'BM-1', 'description' => 'Filter', 'qty' => 1],
            ['id' => 999021, 'matNO' => 'BM-1', 'description' => 'Filter', 'qty' => 1],
        ]);

        $this->assertCount(1, $materials);
    }
}
