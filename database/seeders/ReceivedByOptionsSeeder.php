<?php

namespace Database\Seeders;

use App\Models\ReceivedByOption;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReceivedByOptionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $options = [
            'Lab Manager' => 'مدير المختبر',
            'Lab Technician' => 'فني مختبر',
            'Quality Control Manager' => 'مدير مراقبة الجودة',
            'Quality Control Technician' => 'فني مراقبة الجودة',
            'Maintenance Supervisor' => 'مشرف الصيانة',
            'Maintenance Technician' => 'فني صيانة',
            'Department Head' => 'رئيس القسم',
            'Shift Supervisor' => 'مشرف الوردية',
            'Instrument Operator' => 'مشغل الأجهزة',
            'Senior Technician' => 'فني أول',
            'Junior Technician' => 'فني مبتدئ',
            'Trainee' => 'متدرب',
            'External Contractor' => 'مقاول خارجي',
            'Service Engineer' => 'مهندس خدمات',
            'Customer Representative' => 'مندوب العملاء',
        ];

        DB::table('received_by_options')->truncate();
        foreach ($options as $key => $option) {
            ReceivedByOption::create([
                'label' => $key,
                'options_en' => $key,
                'options_ar' => $option,
                'is_active' => true,
            ]);
        }
    }
}