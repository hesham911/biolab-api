<?php

namespace Database\Seeders;

use App\Models\ReceivedByOption;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ReceivedByOptionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $options = [
            'Lab Manager',
            'Lab Technician',
            'Quality Control Manager',
            'Quality Control Technician',
            'Maintenance Supervisor',
            'Maintenance Technician',
            'Department Head',
            'Shift Supervisor',
            'Instrument Operator',
            'Senior Technician',
            'Junior Technician',
            'Trainee',
            'External Contractor',
            'Service Engineer',
            'Customer Representative',
        ];

        foreach ($options as $option) {
            ReceivedByOption::create([
                'label' => $option,
                'is_active' => true,
            ]);
        }
    }
}