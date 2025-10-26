<?php

namespace App\Services\LegacyImport;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;

class VendorBranchResolver
{
    protected array $cityMap;
    protected array $synonyms;
    protected array $areaOverrides;
    protected int $countryId;
    protected int $companyOrgId;

    public function __construct()
    {
        $this->cityMap = config('legacy_import.branch_city_map', []);
        $this->synonyms = config('legacy_import.city_synonyms', []);
        $this->areaOverrides = config('legacy_import.area_city_overrides', []);
        $this->countryId = config('legacy_import.target_country_id', 248);
        $this->companyOrgId = config('legacy_import.company_org_id', 1);
    }

    /**
     * Find city info by legacy branch ID
     */
    public function resolveBranchCity(int $branchId): ?array
    {
        $cityInfo = $this->cityMap[$branchId] ?? null;
        if (!$cityInfo) {
            return null;
        }

        // Ensure all required fields are present
        return [
            'city_id' => $cityInfo['city_id'],
            'state_id' => $cityInfo['state_id'] ?? config('legacy_import.fallback_state_id'),
            'country_id' => $cityInfo['country_id'] ?? config('legacy_import.fallback_country_id'),
            'name' => $cityInfo['name'],
        ];
    }

    /**
     * Find city info by area ID (for overrides)
     */
    public function resolveAreaCity(int $areaId): ?array
    {
        $cityInfo = $this->areaOverrides[$areaId] ?? null;
        if (!$cityInfo) {
            return null;
        }

        // Ensure all required fields are present
        return [
            'city_id' => $cityInfo['city_id'],
            'state_id' => $cityInfo['state_id'] ?? config('legacy_import.fallback_state_id'),
            'country_id' => $cityInfo['country_id'] ?? config('legacy_import.fallback_country_id'),
            'name' => $cityInfo['name'],
        ];
    }

    /**
     * Find city by name using synonyms
     */
    public function findCityByName(string $name): ?array
    {
        // Clean the name
        $name = trim($name);
        if (empty($name)) {
            return null;
        }

        // Try exact match first
        $city = DB::table('cities')
            ->where('country_id', $this->countryId)
            ->where('name', $name)
            ->first();

        if ($city) {
            return [
                'city_id' => $city->id,
                'state_id' => $city->state_id ?? config('legacy_import.fallback_state_id'),
                'country_id' => $city->country_id ?? config('legacy_import.fallback_country_id'),
                'name' => $city->name,
            ];
        }

        // Try synonyms
        foreach ($this->synonyms as $cityName => $variants) {
            if (in_array($name, $variants, true)) {
                $city = DB::table('cities')
                    ->where('country_id', $this->countryId)
                    ->where('name', $cityName)
                    ->first();
                
                if ($city) {
                    return [
                        'city_id' => $city->id,
                        'state_id' => $city->state_id ?? config('legacy_import.fallback_state_id'),
                        'country_id' => $city->country_id ?? config('legacy_import.fallback_country_id'),
                        'name' => $city->name,
                    ];
                }
            }
        }

        // Try fuzzy match within variants
        foreach ($this->synonyms as $cityName => $variants) {
            foreach ($variants as $variant) {
                if (stripos($name, $variant) !== false || stripos($variant, $name) !== false) {
                    $city = DB::table('cities')
                        ->where('country_id', $this->countryId)
                        ->where('name', $cityName)
                        ->first();
                    
                    if ($city) {
                        return [
                            'city_id' => $city->id,
                            'state_id' => $city->state_id ?? config('legacy_import.fallback_state_id'),
                            'country_id' => $city->country_id ?? config('legacy_import.fallback_country_id'),
                            'name' => $city->name,
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Find or create vendor branch for a city
     */
    public function findOrCreateVendorBranch(array $cityInfo): object
    {
        // Try to find existing branch
        $branch = DB::table('branches')
            ->where('organization_id', $this->companyOrgId)
            ->where('city_id', $cityInfo['city_id'])
            ->first();

        if ($branch) {
            return $branch;
        }

        // Create new branch
        $id = DB::table('branches')->insertGetId([
            'name_en' => $cityInfo['name'],
            'name_ar' => $cityInfo['name'], // Could be improved with Arabic names
            'organization_id' => $this->companyOrgId,
            'city_id' => $cityInfo['city_id'],
            'country_id' => $this->countryId,
            'state_id' => $cityInfo['state_id'] ?? null,
            'is_active' => true,
            'address_ar' => '',
            'address_en' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('branches')->where('id', $id)->first();
    }

    /**
     * Get resolution source for reporting
     */
    public function getResolutionSource(int $areaId, ?int $branchId, ?string $name): string
    {
        if (isset($this->areaOverrides[$areaId])) {
            return 'override';
        }

        if ($branchId && isset($this->cityMap[$branchId])) {
            return 'branch_map';
        }

        if ($name && $this->findCityByName($name)) {
            return 'name_match';
        }

        return 'fallback';
    }
}
