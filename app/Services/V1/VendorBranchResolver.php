<?php

namespace App\Services\V1;

use App\Enum\TicketStatusEnum;
use App\Models\Branch;
use App\Models\Engineer;
use App\Models\Ticket;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilderContract;
use Illuminate\Database\Eloquent\Builder;

class VendorBranchResolver
{
    private int $vendorOrganizationId;
    private ?int $defaultVendorBranchId;

    public function __construct()
    {
        $this->vendorOrganizationId = (int) config('branches.vendor_organization_id', 1);
        $this->defaultVendorBranchId = config('branches.default_vendor_branch_id');
    }

    public function resolveForCustomerBranch(Branch $customerBranch): ?Branch
    {
        // أولوية: لو الفرع العميل مرتبط بفرع Biolab محدد استخدمه مباشرة
        if (!empty($customerBranch->biolab_branch_id)) {
            $linked = Branch::query()
                ->where('id', $customerBranch->biolab_branch_id)
                ->where('organization_id', $this->vendorOrganizationId)
                ->where('is_active', true)
                ->first();
            if ($linked) {
                return $linked;
            }
        }

        $base = $this->queryBaseVendorBranches();

        // Try by same city
        $byCity = (clone $base)
            ->where('city_id', $customerBranch->city_id);

        $branch = $this->pickLowestLoad($byCity)->first();
        if ($branch) {
            return $branch;
        }

        // Fallback: same state
        $byState = (clone $base)
            ->where('state_id', $customerBranch->state_id);

        $branch = $this->pickLowestLoad($byState)->first();
        if ($branch) {
            return $branch;
        }

        // Fallback: nearest by GPS if customer branch has lat/lng
        if (!empty($customerBranch->latitude) && !empty($customerBranch->longitude)) {
            $nearest = (clone $base);
            $branch = $this->orderByDistance($nearest, (float) $customerBranch->latitude, (float) $customerBranch->longitude)
                ->first();
            if ($branch) {
                return $branch;
            }
        }

        // Fallback: configured default
        return $this->resolveDefault();
    }

    public function resolveForCity(int $cityId): ?Branch
    {
        $base = $this->queryBaseVendorBranches();

        $byCity = (clone $base)->where('city_id', $cityId);

        $branch = $this->pickLowestLoad($byCity)->first();
        if ($branch) {
            return $branch;
        }

        return $this->resolveDefault();
    }

    public function resolveForPeriodic(Engineer $engineer, Branch $customerBranch): ?Branch
    {
        // أولوية: لو الفرع العميل مرتبط بفرع Biolab محدد استخدمه مباشرة
        if (!empty($customerBranch->biolab_branch_id)) {
            $linked = Branch::query()
                ->where('id', $customerBranch->biolab_branch_id)
                ->where('organization_id', $this->vendorOrganizationId)
                ->where('is_active', true)
                ->first();
            if ($linked) {
                return $linked;
            }
        }

        // Candidate set: engineer's branches ∩ vendor branches (org_id=1 & vendor/both) & active
        $engineerVendorBranches = $this->queryBaseVendorBranches()
            ->whereIn('branches.id', $engineer->branches()->pluck('branch_id'));

        // Same city as customer branch
        $cityCandidates = (clone $engineerVendorBranches)->where('city_id', $customerBranch->city_id);
        $branch = $this->pickLowestLoad($cityCandidates)->first();
        if ($branch) {
            return $branch;
        }

        // Same state as customer branch
        $stateCandidates = (clone $engineerVendorBranches)->where('state_id', $customerBranch->state_id);
        $branch = $this->pickLowestLoad($stateCandidates)->first();
        if ($branch) {
            return $branch;
        }

        // Any of engineer's vendor branches, lowest load
        $branch = $this->pickLowestLoad($engineerVendorBranches)->first();
        if ($branch) {
            return $branch;
        }

        // If engineer has no vendor branches, fallback to customer location based resolver
        return $this->resolveForCustomerBranch($customerBranch);
    }

    public function resolveDefault(): ?Branch
    {
        if ($this->defaultVendorBranchId) {
            return Branch::query()
                ->where('id', $this->defaultVendorBranchId)
                ->where('organization_id', $this->vendorOrganizationId)
                ->whereHas('organization', fn (Builder $q) => $q->vendors())
                ->where('is_active', true)
                ->first();
        }

        // As a last resort, return the lowest-load vendor branch overall
        $base = $this->queryBaseVendorBranches();
        return $this->pickLowestLoad($base)->first();
    }

    private function queryBaseVendorBranches(): Builder
    {
        return Branch::query()
            ->where('organization_id', $this->vendorOrganizationId)
            ->where('is_active', true)
            ->whereHas('organization', function (Builder $q) {
                $q->vendors();
            })
            ->select('branches.*');
    }

    private function withActiveLoad(Builder $query): Builder
    {
        return $query->addSelect([
            'active_load' => Ticket::query()
                ->selectRaw('COUNT(*)')
                ->whereColumn('assigned_branch_id', 'branches.id')
                ->whereIn('status', [
                    TicketStatusEnum::REQUESTED,
                    TicketStatusEnum::ASSIGN,
                    TicketStatusEnum::ASSIGN,
                ])
        ]);
    }

    private function pickLowestLoad(Builder $query): Builder
    {
        $q = $this->withActiveLoad($query);
        return $q->orderBy('active_load')
            ->orderBy('branches.created_at');
    }

    private function orderByDistance(Builder $query, float $lat, float $lng): Builder
    {
        // Prefer MySQL/MariaDB function if available; fallback to Haversine formula
        $supportsStDistanceSphere = false; // default to Haversine for broader compatibility

        if ($supportsStDistanceSphere) {
            return $this->withActiveLoad($query)
                ->orderByRaw(
                    'ST_Distance_Sphere(point(branches.longitude, branches.latitude), point(?, ?)) asc',
                    [$lng, $lat]
                )
                ->orderBy('active_load')
                ->orderBy('branches.created_at');
        }

        // Haversine (distance in meters)
        $haversine = '6371000 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(? - ABS(branches.latitude)) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(ABS(branches.latitude))) * POWER(SIN(RADIANS(? - branches.longitude) / 2), 2)))';

        return $this->withActiveLoad($query)
            ->orderByRaw($haversine . ' asc', [$lat, $lat, $lng])
            ->orderBy('active_load')
            ->orderBy('branches.created_at');
    }
}


