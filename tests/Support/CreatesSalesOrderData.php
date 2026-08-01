<?php

namespace Tests\Support;

use App\Enum\PermissionTypesEnum;
use App\Enum\ProductSerialsStatusEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Employee;
use App\Models\Exhibition;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Seller;
use App\Models\Stocker;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Builds the Sales Ticket fixtures. The operational models have no factories,
 * so records are created directly along with the Employee that carries the
 * participant's name.
 */
trait CreatesSalesOrderData
{
    protected function makeOrganization(string $name = 'Biolab'): Organization
    {
        $type = OrganizationType::query()->firstOrCreate(
            ['code' => 'vendor'],
            [
                'name_en' => 'Vendor',
                'name_ar' => 'Vendor',
                'role_scope' => 'vendor',
                'is_active' => true,
            ]
        );

        return Organization::query()->create([
            'name_en' => $name,
            'name_ar' => $name,
            'type_id' => $type->id,
            'role' => 'vendor',
            'is_active' => true,
        ]);
    }

    protected function makeBranch(string $name = 'Main Branch', ?Organization $organization = null): Branch
    {
        $organization ??= $this->makeOrganization();

        [$countryId, $stateId, $cityId] = $this->ensureGeo();

        return Branch::query()->create([
            'name_en' => $name,
            'name_ar' => $name,
            'organization_id' => $organization->id,
            'country_id' => $countryId,
            'state_id' => $stateId,
            'city_id' => $cityId,
            'address_ar' => $name,
            'address_en' => $name,
            'is_active' => true,
        ]);
    }

    /**
     * Branches require a full country/state/city chain.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    protected function ensureGeo(): array
    {
        $countryId = DB::table('countries')->value('id') ?? DB::table('countries')->insertGetId([
            'iso2' => 'EG', 'iso3' => 'EGY', 'name' => 'Egypt', 'status' => 1, 'phone_code' => '20',
            'region' => 'Africa', 'subregion' => 'Northern Africa',
        ]);

        $stateId = DB::table('states')->where('country_id', $countryId)->value('id')
            ?? DB::table('states')->insertGetId([
                'country_id' => $countryId, 'name' => 'Cairo', 'country_code' => 'EG',
            ]);

        $cityId = DB::table('cities')->where('state_id', $stateId)->value('id')
            ?? DB::table('cities')->insertGetId([
                'country_id' => $countryId, 'state_id' => $stateId, 'name' => 'Cairo', 'country_code' => 'EG',
            ]);

        return [(int) $countryId, (int) $stateId, (int) $cityId];
    }

    /**
     * Create an operational participant (Seller/Exhibition/Stocker/Delivery)
     * together with its Employee record and branch link.
     *
     * @param  class-string  $model
     */
    protected function makeEmployable(string $model, string $name, ?Branch $branch = null): object
    {
        $branch ??= $this->makeBranch();

        $employable = $model::query()->create([
            'is_active' => true,
            'current_branch_id' => $branch->id,
        ]);

        $employable->employee()->create([
            'name' => $name,
            'username' => str()->random(12),
            'email' => str()->random(10).'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $employable->branches()->attach($branch->id, ['is_available' => true]);

        return $employable->fresh(['employee']);
    }

    protected function makeSeller(string $name = 'Ahmed Seller', ?Branch $branch = null): Seller
    {
        return $this->makeEmployable(Seller::class, $name, $branch);
    }

    protected function makeExhibition(string $name = 'Main Exhibition', ?Branch $branch = null): Exhibition
    {
        return $this->makeEmployable(Exhibition::class, $name, $branch);
    }

    protected function makeStocker(string $name = 'Main Stock', ?Branch $branch = null): Stocker
    {
        return $this->makeEmployable(Stocker::class, $name, $branch);
    }

    protected function makeDelivery(string $name = 'Mohamed Delivery', ?Branch $branch = null): Delivery
    {
        return $this->makeEmployable(Delivery::class, $name, $branch);
    }

    protected function makeCustomer(string $name = 'Client Contact', ?Organization $organization = null): Customer
    {
        $organization ??= $this->makeOrganization('Client Org');

        $customer = Customer::query()->create([
            'organization_id' => $organization->id,
            'type' => 'owner',
            'is_active' => true,
        ]);

        $customer->employee()->create([
            'name' => $name,
            'username' => str()->random(12),
            'email' => str()->random(10).'@example.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        return $customer->fresh(['employee']);
    }

    /** The Employee record is the authenticated principal for mobile apps. */
    protected function employeeOf(object $employable): Employee
    {
        return $employable->employee;
    }

    protected function makeProductSerial(?Branch $branch = null): ProductSerial
    {
        $product = Product::query()->create([
            'name_en' => 'Analyzer',
            'name_ar' => 'محلل',
            'model' => 'AN-'.str()->random(4),
            'description_en' => 'Test analyzer',
            'description_ar' => 'Test analyzer',
            'price' => 100,
            'is_active' => true,
        ]);

        return ProductSerial::query()->create([
            'product_id' => $product->id,
            'branch_id' => $branch?->id,
            'serial_number' => 'SN-'.str()->random(8),
            'status' => ProductSerialsStatusEnum::AVAILABLE->value,
            'is_blocked' => false,
        ]);
    }

    /**
     * Dashboard user with the Sales Ticket permissions granted directly.
     *
     * @param  list<string>  $permissions
     */
    protected function makeDashboardUser(array $permissions = ['sales-ticket-show', 'sales-ticket-create', 'sales-ticket-assign-delivery', 'sales-ticket-delete'], ?Branch $branch = null, string $type = 'admin'): User
    {
        $user = User::factory()->create([
            'is_active' => true,
            'type' => $type,
            'current_branch_id' => $branch?->id,
        ]);

        // The permission records must exist even when none are granted:
        // hasPermissionTo() throws for an unknown permission name.
        foreach (['sales-ticket-show', 'sales-ticket-create', 'sales-ticket-assign-delivery', 'sales-ticket-delete'] as $permission) {
            $this->ensurePermission($permission);
        }

        foreach ($permissions as $permission) {
            $user->givePermissionTo($this->ensurePermission($permission));
        }

        return $user->fresh();
    }

    protected function ensurePermission(string $name): Permission
    {
        return Permission::query()->firstOrCreate(
            ['name' => $name, 'guard_name' => 'api'],
            [
                'slug_en' => $name,
                'slug_ar' => $name,
                'type' => PermissionTypesEnum::ALL,
                'group' => 'sales-tickets',
                'group_label_ar' => 'sales',
                'group_label_en' => 'sales',
            ]
        );
    }
}
