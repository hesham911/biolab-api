<?php

namespace Tests\Unit;

use App\Models\TicketReportForm;
use Tests\TestCase;

class TicketReportFormTest extends TestCase
{
    /**
     * Test materials summary merges legacy and new fields
     */
    public function test_materials_summary_merges_fields()
    {
        $form = new TicketReportForm();
        $form->mat_no = 'PART-123';
        $form->description = 'Test Part';
        $form->quantity = 2;
        $form->materials_used = [
            ['part_no' => 'PART-456', 'description' => 'Another Part', 'qty' => 1],
        ];

        $materials = $form->getMaterialsSummary();

        $this->assertCount(2, $materials);
        $this->assertEquals('PART-123', $materials[0]['part_no']);
        $this->assertEquals('PART-456', $materials[1]['part_no']);
    }

    /**
     * Test actions list merges legacy and new fields
     */
    public function test_actions_list_merges_fields()
    {
        $form = new TicketReportForm();
        $form->action = 'Replaced sensor';
        $form->actions_taken = ['Calibrated device', 'Tested all functions'];

        $actions = $form->getActionsList();

        $this->assertCount(3, $actions);
        $this->assertContains('Replaced sensor', $actions);
        $this->assertContains('Calibrated device', $actions);
    }

    /**
     * Test set materials from array updates both fields
     */
    public function test_set_materials_updates_both_fields()
    {
        $form = new TicketReportForm();
        $materials = [
            ['part_no' => 'PART-789', 'description' => 'Primary Part', 'qty' => 3],
            ['part_no' => 'PART-101', 'description' => 'Secondary Part', 'qty' => 1],
        ];

        $form->setMaterialsFromArray($materials);

        // Legacy fields should have first material
        $this->assertEquals('PART-789', $form->mat_no);
        $this->assertEquals('Primary Part', $form->description);
        $this->assertEquals(3, $form->quantity);

        // JSON field should have all materials
        $this->assertCount(2, $form->materials_used);
    }
}

