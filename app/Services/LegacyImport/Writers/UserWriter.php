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

        // Add branch relationship
        if ($legacyUser->usr_branch) {
            // Add to branchables
            DB::table('branchables')->insert([
                'branch_id' => $legacyUser->usr_branch,
                'branchable_type' => get_class($model),
                'branchable_id' => $model->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Update current_branch_id for engineers
            if ($model instanceof Engineer) {
                $model->update(['current_branch_id' => $legacyUser->usr_branch]);
            }
            // Update branch_id for other role models
            elseif (property_exists($model, 'branch_id')) {
                $model->update(['branch_id' => $legacyUser->usr_branch]);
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
