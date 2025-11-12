<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\OrganizationType;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CompanyOrganizationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = [
            // مزوّدين/شركاء (تظهر عند إنشاء مزوّد/فروع شركتك)
            ['code' => 'service_provider',   'name_en' => 'Service Provider',   'name_ar' => 'مقدم خدمة',       'role_scope' => 'vendor'],
            ['code' => 'maintenance_center', 'name_en' => 'Maintenance Center', 'name_ar' => 'مركز صيانة',      'role_scope' => 'vendor'],
            ['code' => 'distributor',        'name_en' => 'Distributor',        'name_ar' => 'موزّع',           'role_scope' => 'vendor'],
            ['code' => 'manufacturer',       'name_en' => 'Manufacturer',       'name_ar' => 'مصنِّع',          'role_scope' => 'vendor'],
            ['code' => 'importer',           'name_en' => 'Importer',           'name_ar' => 'مستورد',          'role_scope' => 'vendor'],
            ['code' => 'reseller',           'name_en' => 'Reseller',           'name_ar' => 'معيد بيع',        'role_scope' => 'vendor'],
            ['code' => 'wholesaler',         'name_en' => 'Wholesaler',         'name_ar' => 'تاجر جملة',       'role_scope' => 'vendor'],
            ['code' => 'retailer',           'name_en' => 'Retailer',           'name_ar' => 'تجزئة',           'role_scope' => 'vendor'],
            ['code' => 'warehouse',          'name_en' => 'Warehouse/Logistics','name_ar' => 'مخزن/لوجستيات',  'role_scope' => 'vendor'],

//            // عملاء رعاية صحية (تظهر عند إنشاء عميل)
//            ['code' => 'clinic',             'name_en' => 'Clinic',             'name_ar' => 'عيادة',           'role_scope' => 'client'],
//            ['code' => 'polyclinic',         'name_en' => 'Polyclinic',         'name_ar' => 'مجمع عيادات',     'role_scope' => 'client'],
//            ['code' => 'dental_clinic',      'name_en' => 'Dental Clinic',      'name_ar' => 'عيادة أسنان',     'role_scope' => 'client'],
//            ['code' => 'medical_center',     'name_en' => 'Medical Center',     'name_ar' => 'مركز طبي',        'role_scope' => 'client'],
//            ['code' => 'laboratory',         'name_en' => 'Laboratory',         'name_ar' => 'مختبر تحاليل',    'role_scope' => 'client'],
//            ['code' => 'imaging_center',     'name_en' => 'Imaging Center',     'name_ar' => 'مركز أشعة',       'role_scope' => 'client'],
//            ['code' => 'pharmacy',           'name_en' => 'Pharmacy',           'name_ar' => 'صيدلية',          'role_scope' => 'client'],
//            ['code' => 'hospital',           'name_en' => 'Hospital',           'name_ar' => 'مستشفى',          'role_scope' => 'client'],
//            ['code' => 'university_hospital','name_en' => 'University Hospital','name_ar' => 'مستشفى جامعي',    'role_scope' => 'client'],
//            ['code' => 'government_hospital','name_en' => 'Government Hospital','name_ar' => 'مستشفى حكومي',    'role_scope' => 'client'],
//
//            // كيانات أخرى
//            ['code' => 'government_agency',  'name_en' => 'Government Agency',  'name_ar' => 'جهة حكومية',      'role_scope' => 'client'],
//            ['code' => 'ngo',                'name_en' => 'Non-Profit / NGO',   'name_ar' => 'منظمة غير ربحية', 'role_scope' => 'client'],
//            ['code' => 'research_center',    'name_en' => 'Research Center',    'name_ar' => 'مركز أبحاث',      'role_scope' => 'client'],
//            ['code' => 'university',         'name_en' => 'University/Faculty', 'name_ar' => 'جامعة/كلية',       'role_scope' => 'client'],
//            ['code' => 'other',              'name_en' => 'Other',              'name_ar' => 'أخرى',            'role_scope' => 'both'],
        ];

        foreach ($rows as $r) {
            OrganizationType::updateOrCreate(
                ['code' => $r['code']],
                [
                    'name_en'    => $r['name_en'],
                    'name_ar'    => $r['name_ar'],
                    'role_scope' => $r['role_scope'],
                    'is_active'  => true,
                ]
            );
        }

       $orgCompanyType = OrganizationType::where('code', 'service_provider')->firstOrFail();
       Organization::query()->create([
           'name_ar' => 'بايولاب',
           'name_en' => 'Biolab',
           'type_id' => $orgCompanyType->id,
           'role' => 'vendor',
           'is_active' => true,
       ]);
    }
}
