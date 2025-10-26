<?php

namespace App\Services\LegacyImport\Transformers;

use App\Services\LegacyImport\VendorBranchResolver;
use Illuminate\Support\Facades\DB;

class CityResolver {
    protected VendorBranchResolver $resolver;
    protected int $countryId;
    
    public function __construct(VendorBranchResolver $resolver)
    {
        $this->resolver = $resolver;
        $this->countryId = config('legacy_import.target_country_id', 248);
    }
    
    /**
     * Resolve area name to city/state/country IDs
     * Uses fuzzy matching and country filter
     */
    public function resolve(string $nameAr, string $nameEn, ?int $legacyBranchId = null, ?int $areaId = null): array {
        // Try area override first
        if ($areaId) {
            $override = $this->resolver->resolveAreaCity($areaId);
            if ($override) {
                $override['resolution_source'] = 'override';
                return $override;
            }
        }
        
        // Try branch mapping
        if ($legacyBranchId) {
            $branchCity = $this->resolver->resolveBranchCity($legacyBranchId);
            if ($branchCity) {
                $branchCity['resolution_source'] = 'branch_map';
                return $branchCity;
            }
        }

        // Try name matching
        $nameAr = trim($nameAr);
        $nameEn = trim($nameEn);
        
        // Try Arabic name first
        if ($nameAr) {
            $city = $this->resolver->findCityByName($nameAr);
            if ($city) {
                return [
                    'city_id' => $city->id,
                    'state_id' => $city->state_id ?? config('legacy_import.fallback_state_id'),
                    'country_id' => $city->country_id ?? config('legacy_import.fallback_country_id'),
                    'name' => $city->name,
                    'resolution_source' => 'name_match_ar'
                ];
            }
        }
        
        // Try English name
        if ($nameEn) {
            $city = $this->resolver->findCityByName($nameEn);
            if ($city) {
                return [
                    'city_id' => $city->id,
                    'state_id' => $city->state_id ?? config('legacy_import.fallback_state_id'),
                    'country_id' => $city->country_id ?? config('legacy_import.fallback_country_id'),
                    'name' => $city->name,
                    'resolution_source' => 'name_match_en'
                ];
            }
        }
        
        // Fallback to branch's city
        if ($legacyBranchId) {
            $fallback = $this->resolver->resolveBranchCity($legacyBranchId);
            if ($fallback !== null) {
                $fallback['resolution_source'] = 'branch_fallback';
                return $fallback;
            }
        }
        
        // Last resort: default fallback
        $fallbackCityId = config('legacy_import.fallback_city_id');
        $fallbackCity = DB::table('cities')->where('id', $fallbackCityId)->first();

        return [
            'city_id' => $fallbackCityId,
            'state_id' => $fallbackCity ? $fallbackCity->state_id : config('legacy_import.fallback_state_id'),
            'country_id' => $fallbackCity ? $fallbackCity->country_id : config('legacy_import.fallback_country_id'),
            'name' => $fallbackCity ? $fallbackCity->name : 'Aden',
            'resolution_source' => 'default_fallback'
        ];
    }
    
    /**
     * Build a complete areas map from legacy areas_branch
     * Returns: [legacy_ar_id => ['city_id' => x, 'state_id' => y, 'country_id' => z, 'branch_id' => b, 'resolution_source' => s]]
     */
    public function buildAreasMap(): array
    {
        $map = [];
        $areas = DB::connection('mysql_legacy')
            ->table('areas_branch')
            ->get(['ar_id', 'ar_name', 'ar_name_en', 'ar_branch']);
            
        foreach ($areas as $area) {
            $resolved = $this->resolve(
                $area->ar_name ?? '', 
                $area->ar_name_en ?? '',
                $area->ar_branch,
                $area->ar_id
            );
            
            $map[(int)$area->ar_id] = array_merge($resolved, [
                'legacy_branch_id' => $area->ar_branch,
                'area_name_ar' => $area->ar_name,
                'area_name_en' => $area->ar_name_en,
            ]);
        }
        
        return $map;
    }
}