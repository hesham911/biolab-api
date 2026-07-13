<?php

namespace Tests\Unit;

use App\Http\Requests\V1\MobileApps\Engineers\Tickets\CreatePeriodicTicketRequest;
use App\Http\Requests\V1\MobileApps\Engineers\Tickets\SubmitReportFormRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Contract-level validation tests for the canonical `materials` array.
 *
 * These exercise the FormRequest rules directly (no HTTP / DB graph, which is
 * unavailable in this repo because ticket/serial factories do not exist).
 */
class MaterialsValidationTest extends TestCase
{
    private function validateSubmit(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $rules = (new SubmitReportFormRequest)->rules();

        return Validator::make(array_merge([
            'job_completed' => true,
            'instrument_working' => 1,
            'alarm_code' => 'E1',
            'action' => 'Fixed',
        ], $data), $rules);
    }

    public function test_no_materials_is_valid(): void
    {
        $this->assertTrue($this->validateSubmit([])->passes());
    }

    public function test_empty_materials_array_is_valid(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => []])->passes());
    }

    public function test_single_material_is_valid(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => [
            ['part_no' => 'BM-1001', 'manufacturing_no' => 'MN-9001', 'description' => 'Filter', 'qty' => 2],
        ]])->passes());
    }

    public function test_multiple_materials_are_valid(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => [
            ['part_no' => 'BM-1', 'manufacturing_no' => 'MN-1', 'description' => 'Filter', 'qty' => 1],
            ['part_no' => 'BM-2', 'manufacturing_no' => 'MN-2', 'description' => 'Seal', 'qty' => 3],
        ]])->passes());
    }

    public function test_null_part_no_and_manufacturing_no_allowed(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => [
            ['part_no' => null, 'manufacturing_no' => null, 'description' => 'Generic', 'qty' => 1],
        ]])->passes());
    }

    public function test_description_required_per_material(): void
    {
        $v = $this->validateSubmit(['materials' => [['part_no' => 'BM-1', 'qty' => 1]]]);
        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('materials.0.description', $v->errors()->toArray());
    }

    public function test_qty_required_per_material(): void
    {
        $v = $this->validateSubmit(['materials' => [['description' => 'Filter']]]);
        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('materials.0.qty', $v->errors()->toArray());
    }

    public function test_qty_zero_rejected(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => [['description' => 'F', 'qty' => 0]]])->fails());
    }

    public function test_qty_negative_rejected(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => [['description' => 'F', 'qty' => -1]]])->fails());
    }

    public function test_qty_non_integer_rejected(): void
    {
        $this->assertTrue($this->validateSubmit(['materials' => [['description' => 'F', 'qty' => 1.5]]])->fails());
    }

    public function test_empty_material_row_rejected(): void
    {
        $v = $this->validateSubmit(['materials' => [
            ['part_no' => null, 'manufacturing_no' => null, 'description' => '', 'qty' => null],
        ]]);
        $this->assertTrue($v->fails());
    }

    public function test_too_many_materials_rejected(): void
    {
        $rows = [];
        for ($i = 0; $i < 51; $i++) {
            $rows[] = ['description' => "Part {$i}", 'qty' => 1];
        }
        $this->assertTrue($this->validateSubmit(['materials' => $rows])->fails());
    }

    public function test_periodic_request_accepts_materials(): void
    {
        $rules = (new CreatePeriodicTicketRequest)->rules();

        $this->assertArrayHasKey('materials', $rules);
        $this->assertArrayHasKey('materials.*.description', $rules);
        $this->assertArrayNotHasKey('mat_no', $rules);
        $this->assertArrayNotHasKey('quantity', $rules);
    }

    public function test_submit_request_drops_legacy_scalar_material_rules(): void
    {
        $rules = (new SubmitReportFormRequest)->rules();

        $this->assertArrayNotHasKey('mat_no', $rules);
        $this->assertArrayNotHasKey('quantity', $rules);
        $this->assertArrayNotHasKey('description', $rules);
    }
}
