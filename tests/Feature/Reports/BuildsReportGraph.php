<?php

namespace Tests\Feature\Reports;

use App\Enum\ReceivedByCategoryEnum;
use App\Enum\SalesOrderStatusEnum;
use App\Enum\TicketStatusEnum;
use App\Enum\TicketTypeEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;
use App\Models\Manufacturer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ReceivedByOption;
use App\Models\SalesOrder;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketVisit;
use Illuminate\Support\Facades\DB;

/**
 * Builds the minimum database graph the operational reports need. No
 * factories exist for most of these models, so rows are created directly.
 */
trait BuildsReportGraph
{
    /** @var array<string, int> code => received_by_options.id */
    protected array $categoryOptionIds = [];

    protected function seedCategoryOptions(): void
    {
        foreach (ReceivedByCategoryEnum::cases() as $case) {
            $this->categoryOptionIds[$case->value] = ReceivedByOption::create([
                'label' => $case->value,
                'code' => $case->value,
                'options_en' => $case->value,
                'options_ar' => $case->value,
                'is_active' => true,
            ])->id;
        }
    }

    protected function categoryId(ReceivedByCategoryEnum $category): int
    {
        return $this->categoryOptionIds[$category->value];
    }

    protected function makeBranch(string $name = 'Cairo'): Branch
    {
        $type = OrganizationType::firstOrCreate(
            ['code' => 'vendor'],
            ['name_en' => 'Vendor', 'name_ar' => 'مورد', 'is_active' => true]
        );

        $organization = Organization::firstOrCreate(
            ['name_en' => 'BioLab HQ'],
            ['name_ar' => 'بيولاب', 'type_id' => $type->id, 'role' => 'vendor', 'is_active' => true]
        );

        [$countryId, $stateId, $cityId] = $this->geoIds();

        return Branch::create([
            'name_en' => $name,
            'name_ar' => $name,
            'organization_id' => $organization->id,
            'address_en' => $name.' address',
            'address_ar' => $name.' address',
            'country_id' => $countryId,
            'state_id' => $stateId,
            'city_id' => $cityId,
            'is_active' => true,
        ]);
    }

    /**
     * A customer/client branch linked to a BioLab/vendor branch through
     * biolab_branch_id. The branch is owned by a client organization (the
     * "customer" entity of the dashboard Customers page). Pass an existing
     * client organization to link it, or let one be created. These branches
     * must never appear as Customers Data report rows.
     */
    protected function makeCustomerBranch(Branch $biolabBranch, ?Organization $owner = null, string $name = 'Head Office'): Branch
    {
        $owner ??= $this->makeClientOrganization($name);

        [$countryId, $stateId, $cityId] = $this->geoIds();

        return Branch::create([
            'name_en' => $name,
            'name_ar' => $name,
            'organization_id' => $owner->id,
            'biolab_branch_id' => $biolabBranch->id,
            'address_en' => $name.' address',
            'address_ar' => $name.' address',
            'country_id' => $countryId,
            'state_id' => $stateId,
            'city_id' => $cityId,
            'is_active' => true,
        ]);
    }

    protected function makeClientOrganization(string $name = 'Client Org'): Organization
    {
        $type = OrganizationType::firstOrCreate(
            ['code' => 'client'],
            ['name_en' => 'Client', 'name_ar' => 'عميل', 'is_active' => true]
        );

        return Organization::create([
            'name_en' => $name.' '.uniqid(),
            'name_ar' => $name,
            'type_id' => $type->id,
            'role' => 'client',
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function geoIds(): array
    {
        $countryId = DB::table('countries')->value('id')
            ?? DB::table('countries')->insertGetId(['iso2' => 'EG', 'name' => 'Egypt', 'status' => 1, 'phone_code' => '20', 'iso3' => 'EGY', 'region' => 'Africa', 'subregion' => 'Northern Africa']);
        $stateId = DB::table('states')->value('id')
            ?? DB::table('states')->insertGetId(['country_id' => $countryId, 'name' => 'Cairo', 'country_code' => 'EG']);
        $cityId = DB::table('cities')->value('id')
            ?? DB::table('cities')->insertGetId(['country_id' => $countryId, 'state_id' => $stateId, 'name' => 'Cairo', 'country_code' => 'EG']);

        return [(int) $countryId, (int) $stateId, (int) $cityId];
    }

    protected function makeCustomer(string $name = 'Alpha Lab'): Customer
    {
        $type = OrganizationType::firstOrCreate(
            ['code' => 'client'],
            ['name_en' => 'Client', 'name_ar' => 'عميل', 'is_active' => true]
        );

        $organization = Organization::create([
            'name_en' => $name,
            'name_ar' => $name,
            'type_id' => $type->id,
            'role' => 'client',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'organization_id' => $organization->id,
            'type' => 'owner',
            'is_active' => true,
        ]);

        $customer->employee()->create([
            'name' => $name.' Contact',
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => bcrypt('password'),
            'type' => 'customer',
            'is_active' => true,
        ]);

        return $customer->fresh(['employee', 'organization']);
    }

    protected function makeSerial(Customer $customer, string $serialNumber = 'SN-001', array $overrides = []): ProductSerial
    {
        $product = $this->makeProduct($overrides);

        return ProductSerial::create([
            'product_id' => $product->id,
            'organization_id' => $customer->organization_id,
            'branch_id' => $overrides['branch_id'] ?? null,
            'serial_number' => $serialNumber,
            'operating_date' => array_key_exists('operating_date', $overrides) ? $overrides['operating_date'] : '2025-01-15',
        ]);
    }

    /**
     * A product/device with its manufacturer. Used to build several serials
     * that share one product (Customer Devices is serial-grain, so one product
     * can appear across many customer-owned serials).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeProduct(array $overrides = []): Product
    {
        $manufacturer = Manufacturer::create([
            'name_en' => $overrides['manufacturer'] ?? 'Roche',
            'name_ar' => $overrides['manufacturer'] ?? 'Roche',
            'is_active' => true,
        ]);

        return Product::create([
            'name_en' => $overrides['device'] ?? 'Analyzer X',
            'name_ar' => $overrides['device'] ?? 'Analyzer X',
            'model' => $overrides['model'] ?? 'AX-100',
            'description_en' => 'Test device',
            'description_ar' => 'جهاز تجريبي',
            'price' => 100,
            'is_active' => true,
            'manufacturer_id' => $manufacturer->id,
        ]);
    }

    /**
     * One physical serial of a given product owned by a specific client
     * organization. Lets tests assign several serials of the same device to
     * different customers.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeOrganizationSerial(Product $product, Organization $organization, string $serialNumber, array $overrides = []): ProductSerial
    {
        return ProductSerial::create([
            'product_id' => $product->id,
            'organization_id' => $organization->id,
            'branch_id' => $overrides['branch_id'] ?? null,
            'serial_number' => $serialNumber,
            'operating_date' => array_key_exists('operating_date', $overrides) ? $overrides['operating_date'] : '2025-01-15',
        ]);
    }

    protected function makeTicket(Customer $customer, ProductSerial $serial, Branch $branch, array $overrides = []): Ticket
    {
        return Ticket::create(array_merge([
            'customer_id' => $customer->id,
            'product_serial_id' => $serial->id,
            'assigned_branch_id' => $branch->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'status' => TicketStatusEnum::ACCEPT,
            'priority' => 'normal',
        ], $overrides));
    }

    protected function makeVisit(Ticket $ticket, Engineer $engineer, ?string $startedAt, ?string $endedAt, int $visitNo = 1): TicketVisit
    {
        return $ticket->visits()->create([
            'visit_no' => $visitNo,
            'engineer_id' => $engineer->id,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'is_final' => true,
        ]);
    }

    protected function makeSalesOrder(Customer $customer, ?Branch $branch = null, array $overrides = []): SalesOrder
    {
        return SalesOrder::create(array_merge([
            'code' => 'SO-'.uniqid(),
            'source' => 'dashboard',
            'customer_id' => $customer->id,
            'branch_id' => $branch?->id,
            'status' => SalesOrderStatusEnum::NEW,
            'priority' => 'normal',
        ], $overrides));
    }

    protected function makeReportForm(TicketVisit $visit, array $overrides = []): TicketReportForm
    {
        return $visit->reportForm()->create(array_merge([
            'received_by' => [],
            'job_completed' => true,
            'action' => 'Replaced filter',
        ], $overrides));
    }
}
