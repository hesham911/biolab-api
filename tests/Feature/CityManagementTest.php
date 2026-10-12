<?php

namespace Tests\Feature;

use App\Enum\AdminTypesEnum;
use App\Enum\PermissionTypesEnum;
use App\Models\City;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nnjeim\World\Models\Country;
use Nnjeim\World\Models\State;
use Tests\TestCase;

class CityManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Country $country;

    private Country $otherCountry;

    private State $state;

    private State $otherCountryState;

    protected function setUp(): void
    {
        parent::setUp();

        $this->country = $this->makeCountry('YE', 'Yemen', 'YEM', 967);
        $this->otherCountry = $this->makeCountry('EG', 'Egypt', 'EGY', 20);

        $this->state = State::query()->create([
            'country_id' => $this->country->id,
            'name' => 'Abyan',
            'country_code' => 'YE',
        ]);

        $this->otherCountryState = State::query()->create([
            'country_id' => $this->otherCountry->id,
            'name' => 'Cairo',
            'country_code' => 'EG',
        ]);

        $this->admin = User::factory()->create([
            'type' => AdminTypesEnum::SUPERADMIN->value,
            'is_active' => true,
        ]);

        $role = Role::query()->create([
            'name' => 'cities-admin',
            'guard_name' => 'api',
            'slug_en' => 'Cities Admin',
            'slug_ar' => 'مدير المدن',
            'type' => PermissionTypesEnum::ALL,
            'is_general' => true,
        ]);
        $role->givePermissionTo(['city-show', 'city-create', 'city-update']);
        $this->admin->assignRole($role);
    }

    public function test_the_app_city_model_is_wired_into_the_world_package(): void
    {
        $this->assertSame(City::class, config('world.models.cities'));
        $this->assertSame('cities', (new City)->getTable());
    }

    public function test_it_lists_cities_paginated(): void
    {
        $this->seedCities(15);
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/dashboard/cities?per_page=10');

        $response->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.per_page', 10);
    }

    public function test_it_searches_cities_by_name_and_by_state_name(): void
    {
        $this->seedCities(3);
        City::query()->create([
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Needle Town',
            'country_code' => 'YE',
        ]);

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/dashboard/cities?search=Needle')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Needle Town');

        $this->getJson('/api/v1/dashboard/cities?search=Abyan')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
    }

    public function test_it_creates_a_city_and_derives_the_country_code(): void
    {
        Sanctum::actingAs($this->admin);

        $response = $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => '  Custom City  ',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Custom City')
            ->assertJsonPath('data.country_code', 'YE')
            ->assertJsonPath('data.state_name', 'Abyan');

        $this->assertDatabaseHas('cities', [
            'name' => 'Custom City',
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'country_code' => 'YE',
        ]);
    }

    public function test_a_created_city_is_returned_by_the_existing_cities_dropdown(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Dropdown City',
        ])->json('data.id');

        $this->getJson('/api/v1/dashboard/geo/cities')
            ->assertOk()
            ->assertJsonFragment(['id' => $created, 'name' => 'Dropdown City']);

        $this->postJson("/api/v1/dashboard/cities/{$created}", [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Dropdown City Renamed',
        ])->assertOk();

        $this->getJson('/api/v1/dashboard/geo/cities')
            ->assertOk()
            ->assertJsonFragment(['id' => $created, 'name' => 'Dropdown City Renamed']);
    }

    public function test_it_shows_and_updates_a_city(): void
    {
        $city = City::query()->create([
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Before',
            'country_code' => 'YE',
        ]);

        Sanctum::actingAs($this->admin);

        $this->getJson("/api/v1/dashboard/cities/{$city->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Before');

        $this->postJson("/api/v1/dashboard/cities/{$city->id}", [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'After',
        ])->assertOk()->assertJsonPath('data.name', 'After');

        $this->assertDatabaseHas('cities', ['id' => $city->id, 'name' => 'After']);
    }

    public function test_it_requires_a_name(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
        ])->assertStatus(400)->assertJsonPath('errors.name.0', trans('cities.validation')['name.required']);
    }

    public function test_it_rejects_a_country_that_does_not_exist(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => 999999,
            'state_id' => $this->state->id,
            'name' => 'Nowhere',
        ])->assertStatus(400)->assertJsonStructure(['errors' => ['country_id']]);
    }

    public function test_it_rejects_a_state_that_belongs_to_another_country(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => $this->country->id,
            'state_id' => $this->otherCountryState->id,
            'name' => 'Mismatched',
        ])->assertStatus(400)->assertJsonPath(
            'errors.state_id.0',
            trans('cities.validation')['state_id.exists']
        );
    }

    public function test_it_rejects_a_duplicate_city_name_within_the_same_state(): void
    {
        City::query()->create([
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Twin',
            'country_code' => 'YE',
        ]);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Twin',
        ])->assertStatus(400)->assertJsonStructure(['errors' => ['name']]);
    }

    public function test_updating_a_city_may_keep_its_own_name(): void
    {
        $city = City::query()->create([
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Keeper',
            'country_code' => 'YE',
        ]);

        Sanctum::actingAs($this->admin);

        $this->postJson("/api/v1/dashboard/cities/{$city->id}", [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Keeper',
        ])->assertOk();
    }

    public function test_it_forbids_users_without_city_permissions(): void
    {
        $stranger = User::factory()->create(['type' => AdminTypesEnum::SUPERADMIN->value, 'is_active' => true]);
        Sanctum::actingAs($stranger);

        $this->getJson('/api/v1/dashboard/cities')->assertStatus(403);

        $this->postJson('/api/v1/dashboard/cities', [
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Blocked',
        ])->assertStatus(403);
    }

    public function test_city_management_does_not_expose_a_delete_route(): void
    {
        $city = City::query()->create([
            'country_id' => $this->country->id,
            'state_id' => $this->state->id,
            'name' => 'Permanent',
            'country_code' => 'YE',
        ]);

        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/v1/dashboard/cities/{$city->id}")->assertStatus(405);
        $this->assertDatabaseHas('cities', ['id' => $city->id]);
    }

    public function test_the_city_permissions_exist(): void
    {
        foreach (['city-show', 'city-create', 'city-update'] as $name) {
            $this->assertTrue(
                Permission::query()->where('name', $name)->where('guard_name', 'api')->exists(),
                "Missing permission [{$name}]."
            );
        }
    }

    private function makeCountry(string $iso2, string $name, string $iso3, int $phoneCode): Country
    {
        return Country::query()->create([
            'iso2' => $iso2,
            'name' => $name,
            'status' => 1,
            'phone_code' => $phoneCode,
            'iso3' => $iso3,
            'region' => 'Asia',
            'subregion' => 'Western Asia',
        ]);
    }

    private function seedCities(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            City::query()->create([
                'country_id' => $this->country->id,
                'state_id' => $this->state->id,
                'name' => "City {$i}",
                'country_code' => 'YE',
            ]);
        }
    }
}
