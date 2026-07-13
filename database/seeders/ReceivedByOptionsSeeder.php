<?php

namespace Database\Seeders;

use App\Models\ReceivedByOption;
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

        $reportCategories = [
            'emergency_call' => ['en' => 'Emergency call', 'ar' => 'مكالمة طوارئ'],
            'installation' => ['en' => 'Installation', 'ar' => 'تركيب'],
            'ppm' => ['en' => 'PPM', 'ar' => 'صيانة وقائية دورية'],
            'workshop' => ['en' => 'Workshop', 'ar' => 'ورشة'],
            'on_call' => ['en' => 'On call', 'ar' => 'تحت الطلب'],
        ];

        foreach ($reportCategories as $code => $labels) {
            ReceivedByOption::create([
                'label' => $labels['en'],
                'code' => $code,
                'options_en' => $labels['en'],
                'options_ar' => $labels['ar'],
                'is_active' => true,
            ]);
        }
    }
}
