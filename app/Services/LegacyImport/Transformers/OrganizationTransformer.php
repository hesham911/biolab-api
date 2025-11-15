<?php

namespace App\Services\LegacyImport\Transformers;

use App\Services\LegacyImport\Writers\OrgTypeWriter;

class OrganizationTransformer {
    protected OrgTypeWriter $orgTypeWriter;

    public function __construct(OrgTypeWriter $orgTypeWriter)
    {
        $this->orgTypeWriter = $orgTypeWriter;
    }

    public function fromCustomerRow(array $r): array {
        $nameAr = $r['cstm_name'] ?? '';
        $nameEn = $r['cstm_name_en'] ?? $nameAr;

        return [
            'name_ar'          => $nameAr,
            'name_en'          => $nameEn,
            'type_id'          => $this->mapTypeId((int)($r['cstm_type'] ?? 0)),
            'role'             => 'client',
            'is_active'        => 1,
            'legacy_cstm_id'   => (int)$r['cstm_id'], // Save legacy customer ID
        ];
    }

    /**
     * Build head branch payload with area mapping support
     * 
     * @param array $r - legacy customer row
     * @param int|null $orgId - organization ID
     * @param array|null $areasMap - map of legacy ar_id => ['city_id', 'state_id', 'country_id']
     */
    public function headBranchPayload(array $r, ?int $orgId, ?array $areasMap = null): array {
        $nameAr = config('legacy_import.default_branch_name_ar', 'الفرع الرئيسي');
        $nameEn = config('legacy_import.default_branch_name_en', 'Head Office');
        $addressAr = $r['cstm_address'] ?? '';
        $addressEn = $addressAr;

        // Try to map area to city/state/country
        $cityId = config('legacy_import.fallback_city_id');
        $stateId = config('legacy_import.fallback_state_id');
        $countryId = config('legacy_import.fallback_country_id');

        $legacyAreaId = $r['cstm_area'] ?? null;
        if ($legacyAreaId && $areasMap && isset($areasMap[$legacyAreaId])) {
            $mapped = $areasMap[$legacyAreaId];
            $cityId = $mapped['city_id'] ?? $cityId;
            $stateId = $mapped['state_id'] ?? $stateId;
            $countryId = $mapped['country_id'] ?? $countryId;
        }

        // Get biolab_branch_id from legacy cstm_branch
        $biolabBranchId = !empty($r['cstm_branch']) ? (int)$r['cstm_branch'] : null;

        return [
            'name_en'        => $nameEn,
            'name_ar'        => $nameAr,
            'organization_id'=> $orgId,
            'latitude'       => null,
            'longitude'      => null,
            'country_id'     => $countryId,
            'state_id'       => $stateId,
            'city_id'        => $cityId,
            'is_active'      => 1,
            'address_ar'     => $addressAr,
            'address_en'     => $addressEn,
            'biolab_branch_id' => $biolabBranchId,
        ];
    }

    /**
     * Map legacy type_id to new organization_type_id via code lookup
     */
    protected function mapTypeId(int $legacyTypeId): int {
        if ($legacyTypeId === 0) {
            // Default to first client type or create a default
            return 1;
        }

        $code = "legacy-{$legacyTypeId}";
        $type = $this->orgTypeWriter->findByCode($code);

        return $type ? $type->id : 1;
    }
}