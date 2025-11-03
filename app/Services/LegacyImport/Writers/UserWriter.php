<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\User;
use App\Models\Engineer;
use App\Models\Seller;
use App\Models\Exhibition;
use App\Models\Delivery;
use App\Models\Stocker;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserWriter
{
    public function createManagementUser(array $payload, int $legacyUserId): ?User
    {
        if (!$this->isDryRun) {
            $user = User::create($payload);
            
            // Assign super-admin role
            $user->assignRole('super-admin');
            
            $this->trackLegacyUser($legacyUserId, 'Management', $user);
            return $user;
        }
        return null;
    }

    public function createEngineer(array $payload, int $legacyUserId): ?Engineer
    {
        if (!$this->isDryRun) {
            $engineer = Engineer::create($payload);
            $this->createEmployee($engineer, $payload, $legacyUserId);
            $this->trackLegacyUser($legacyUserId, 'Technical Support', $engineer);
            return $engineer;
        }
        return null;
    }

    public function createSeller(array $payload, int $legacyUserId): ?Seller
    {
        if (!$this->isDryRun) {
            $seller = Seller::create($payload);
            $this->createEmployee($seller, $payload, $legacyUserId);
            $this->trackLegacyUser($legacyUserId, 'SalesPerson', $seller);
            return $seller;
        }
        return null;
    }

    public function createExhibitionStaff(array $payload, int $legacyUserId): ?Exhibition
    {
        if (!$this->isDryRun) {
            $exhibition = Exhibition::create($payload);
            $this->createEmployee($exhibition, $payload, $legacyUserId);
            $this->trackLegacyUser($legacyUserId, 'Exhibition Person', $exhibition);
            return $exhibition;
        }
        return null;
    }

    public function createDeliveryStaff(array $payload, int $legacyUserId): ?Delivery
    {
        if (!$this->isDryRun) {
            $delivery = Delivery::create($payload);
            $this->createEmployee($delivery, $payload, $legacyUserId);
            $this->trackLegacyUser($legacyUserId, 'Delivery', $delivery);
            return $delivery;
        }
        return null;
    }

    public function createStockKeeper(array $payload, int $legacyUserId): ?Stocker
    {
        if (!$this->isDryRun) {
            $stocker = Stocker::create($payload);
            $this->createEmployee($stocker, $payload, $legacyUserId);
            $this->trackLegacyUser($legacyUserId, 'Stock Keeper', $stocker);
            return $stocker;
        }
        return null;
    }

    protected function createEmployee($model, array $payload, int $legacyUserId): void
    {
        $legacyUser = DB::connection('mysql_legacy')
            ->table('users')
            ->where('usr_id', $legacyUserId)
            ->first();

        if (!$legacyUser) {
            return;
        }

        // Create employee record
        $employee = Employee::create([
            'name' => $payload['name'],
            'email' => $payload['email'],
            'username' => $payload['username'],
            'password' => $payload['password'],
            'type' => $payload['type'],
            'is_active' => $payload['is_active'],
            'employable_type' => get_class($model),
            'employable_id' => $model->id,
        ]);

        // Add branch relationship - MUST use company branches only (organization_id = 1)
        if ($legacyUser->usr_branch) {
            // Get company organization ID
            $companyOrgId = config('legacy_import.company_org_id', 1);
            
            // First: Try to find company branch with same ID as legacy branch
            // Branches are created with same IDs (br_id = id) in LegacyMigrateBranches
            $companyBranch = DB::table('branches')
                ->where('id', $legacyUser->usr_branch)
                ->where('organization_id', $companyOrgId)
                ->first();
            
            // If not found, try to find by legacy branch info (matching by city)
            if (!$companyBranch) {
                // Get legacy branch info
                $legacyBranch = DB::connection('mysql_legacy')
                    ->table('branches')
                    ->where('br_id', $legacyUser->usr_branch)
                    ->first();
                
                if ($legacyBranch) {
                    // Use VendorBranchResolver to find matching city
                    $resolver = app(\App\Services\LegacyImport\VendorBranchResolver::class);
                    $cityInfo = $resolver->resolveBranchCity($legacyBranch->br_id);
                    
                    if ($cityInfo) {
                        // Find company branch in same city
                        $companyBranch = DB::table('branches')
                            ->where('organization_id', $companyOrgId)
                            ->where('city_id', $cityInfo['city_id'])
                            ->where('is_active', true)
                            ->first();
                    }
                }
                
                // Last resort: only if no matching branch found, get first company branch
                // This should rarely happen if branches were migrated correctly
                if (!$companyBranch) {
                    $companyBranch = DB::table('branches')
                        ->where('organization_id', $companyOrgId)
                        ->where('is_active', true)
                        ->orderBy('id')
                        ->first();
                }
            }
            
            // Only proceed if we found a company branch
            if ($companyBranch) {
                // Check if relationship already exists
                $existingRelation = DB::table('branchables')
                    ->where('branch_id', $companyBranch->id)
                    ->where('branchable_type', get_class($model))
                    ->where('branchable_id', $model->id)
                    ->exists();
                
                if (!$existingRelation) {
                    // Add to branchables
                    DB::table('branchables')->insert([
                        'branch_id' => $companyBranch->id,
                        'branchable_type' => get_class($model),
                        'branchable_id' => $model->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                
                // Update current_branch_id for engineers
                if ($model instanceof Engineer) {
                    $model->update(['current_branch_id' => $companyBranch->id]);
                }
                // Update branch_id for other role models
                elseif (property_exists($model, 'branch_id')) {
                    $model->update(['branch_id' => $companyBranch->id]);
                }
            }
        }
    }

    protected function trackLegacyUser(int $legacyUserId, string $jobType, $model): void
    {
        $legacyUser = DB::connection('mysql_legacy')
            ->table('users')
            ->where('usr_id', $legacyUserId)
            ->first();

        if (!$legacyUser) {
            return;
        }

        DB::table('legacy_user_ids')->insert([
            'legacy_usr_id' => $legacyUserId,
            'legacy_job_type' => $jobType,
            'userable_type' => get_class($model),
            'userable_id' => $model->id,
            'old_username' => $legacyUser->usr_phone,
            'old_branch' => $legacyUser->usr_branch,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function __construct(protected bool $isDryRun = false)
    {
    }
}
