<?php
namespace App\Services\LegacyImport\Transformers;

use App\Services\LegacyImport\VendorBranchResolver;
use Illuminate\Support\Facades\DB;

class CompanyBranchTransformer {
    protected VendorBranchResolver $resolver;
    
    public function __construct(VendorBranchResolver $resolver)
    {
        $this->resolver = $resolver;
    }
    
    public function fromLegacyCompanyBranch(array $r, int $companyOrgId): array {
        $nameAr = $r['br_name'] ?? '';
        $nameEn = $r['br_name_en'] ?? ($r['br_name'] ?? '');
        $desc   = $r['br_desc'] ?? '';
        $branchId = $r['br_id'] ?? null;

        // Try to resolve city based on branch ID first
        if ($branchId) {
            $cityInfo = $this->resolver->resolveBranchCity($branchId);
            if ($cityInfo) {
                return $this->buildBranchPayload($branchId, $nameAr, $nameEn, $desc, $companyOrgId, $cityInfo);
            }
        }

        // Try by name
        if ($nameEn) {
            $cityInfo = $this->resolver->findCityByName($nameEn);
            if ($cityInfo) {
                return $this->buildBranchPayload($branchId, $nameAr, $nameEn, $desc, $companyOrgId, $cityInfo);
            }
        }

        // Try Arabic name
        if ($nameAr) {
            $cityInfo = $this->resolver->findCityByName($nameAr);
            if ($cityInfo) {
                return $this->buildBranchPayload($branchId, $nameAr, $nameEn, $desc, $companyOrgId, $cityInfo);
            }
        }

        // Fallback to default (Aden)
        return $this->buildBranchPayload($branchId, $nameAr, $nameEn, $desc, $companyOrgId, [
            'city_id' => config('legacy_import.fallback_city_id'),
            'state_id' => config('legacy_import.fallback_state_id'),
            'country_id' => config('legacy_import.fallback_country_id'),
            'name' => 'Aden',
        ]);
    }
    
    /**
     * Build branch payload with city info
     * 
     * @param int|null $legacyBranchId The original br_id from legacy database (to preserve IDs)
     */
    protected function buildBranchPayload(
        ?int $legacyBranchId,
        string $nameAr,
        string $nameEn,
        string $desc,
        int $companyOrgId,
        array $cityInfo
    ): array {
        $payload = [
            'name_en'        => $nameEn,
            'name_ar'        => $nameAr,
            'organization_id'=> $companyOrgId,
            'latitude'       => null,
            'longitude'      => null,
            'country_id'     => $cityInfo['country_id'],
            'state_id'       => $cityInfo['state_id'],
            'city_id'        => $cityInfo['city_id'],
            'is_active'      => 1,
            'address_ar'     => $desc,
            'address_en'     => $desc,
        ];
        
        // Preserve legacy branch ID if available
        if ($legacyBranchId) {
            $payload['id'] = $legacyBranchId;
        }
        
        return $payload;
    }
}