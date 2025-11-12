<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Customers\Organizations;

use App\Http\Requests\V1\Customers\Mobile\UpdateCustomerRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\OrganizationType;
use App\Services\V1\Phone\PhoneService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrganizationsController
{
    use ApiResponse;
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $customer =  $user->load(
            'employable',
            'employable.phones',
            'employable.organization',
            'employable.branches',
            'employable.branches.customers.employee'
        );

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data:$customer,
            status:200
        );
    }

    public function getOrganizationTypes(): JsonResponse
    {
        $data = OrganizationType::query()->forRole('client')->get();

        return $this->apiResponse(
            statusMessage: 'success',
            message: 'success retrieve data ',
            data:$data,
            status:200
        );
    }

    public function update(UpdateCustomerRequest $request, PhoneService $phones): JsonResponse
    {
        $user     = $request->user();
        $rootCust = $user->employable;

        $branch = $this->resolveBranch($request, $rootCust);
        if (!$branch) {
            return $this->validationApiResponse(
                statusMessage: 'branch_not_found',
                errors: ['branches.id' => ['Branch not found for current user/organization']],
                status: 422
            );
        }

        DB::beginTransaction();
        try {
            $this->updateOrganization($request, $branch);
            $this->updateOwner($request, $rootCust, $phones);
            $this->upsertCustomers($request, $branch, $phones);

            DB::commit();

            $out = $user->load(
                'employable',
                'employable.phones',
                'employable.organization',
                'employable.branches',
                'employable.branches.customers.employee'
            );

            return $this->apiResponse(
                statusMessage: 'success',
                message: 'success retrieve data',
                data: $out,
                status: 200
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('update endpoint failed', ['err' => $e->getMessage()]);
            return $this->validationApiResponse(
                statusMessage: 'update_failed',
                errors: ['server' => ['Unexpected error occurred']],
                status: 500
            );
        }
    }

    /** -------- Helpers -------- */

    private function resolveBranch(UpdateCustomerRequest $request, Customer $rootCustomer): object
    {
        $branchId = data_get($request->validated(), 'branches.id');
        if ($branchId) {
            return Branch::query()->find($branchId);
        }
        return $rootCustomer->branches()?->first();
    }

    private function updateOrganization(UpdateCustomerRequest $request, Branch $branch): void
    {
        if (!$request->has('organization')) return;

        $org = $branch->organization()->first();
        if (!$org) return;

        $org->update([
            'name_en' => data_get($request, 'organization.name_en', $org->name_en),
            'name_ar' => data_get($request, 'organization.name_ar', $org->name_ar),
            'website' => data_get($request, 'organization.website', $org->website),
            'type_id' => data_get($request, 'organization.type_id', $org->type_id),
        ]);
    }

    private function updateOwner(UpdateCustomerRequest $request, Customer $rootCustomer, PhoneService $phones): void
    {
        if (!$request->has('owner')) return;

        $user = $request->user();

        $user->update([
            'name'     => data_get($request, 'owner.name', $user->name),
            'username' => data_get($request, 'owner.username', $user->username),
            'email'    => data_get($request, 'owner.email', $user->email),
            'password' => $request->filled('owner.password')
                ? bcrypt((string) data_get($request, 'owner.password'))
                : $user->password,
        ]);

        $ownerPhones = $request->validated('owner.phones', []);
        if (!empty($ownerPhones)) {
            $rootCustomer->phones()->delete();
            $phones->addMany($rootCustomer, $ownerPhones);
            $this->ensurePrimaryPhone($rootCustomer);
        }
    }

    private function upsertCustomers(UpdateCustomerRequest $request, Branch $branch, PhoneService $phones): void
    {
        $rows = $request->validated('customers', []);
        if (!is_array($rows) || empty($rows)) return;

        foreach ($rows as $row) {
            $cid = data_get($row, 'id');

            if ($cid) {
                $this->updateExistingCustomer($row, $phones, $branch);
            } else {
                $this->createNewCustomer($row, $phones, $branch);
            }
        }
    }

    private function updateExistingCustomer(array $row, PhoneService $phones, Branch $branch): void
    {
        $customer = Customer::query()->find(data_get($row, 'id'));
        if (!$customer) return;

        $employee = $customer->employee;
        if ($employee) {

            $employee->update([
                'name'     => data_get($row, 'name', $employee->name),
                'username' => data_get($row, 'username', $employee->username),
                'email'    => data_get($row, 'email', $employee->email),
                'password' => !empty($row['password'])
                    ? bcrypt((string) $row['password'])
                    : $employee->password,
            ]);
        }

        $phonesData = data_get($row, 'phones', []);
        if (!empty($phonesData)) {
            $customer->phones()->delete();
            $phones->addMany($customer, $phonesData);
            $this->ensurePrimaryPhone($customer);
        }

        $branch->customers()->syncWithoutDetaching([$customer->id]);
    }

    private function createNewCustomer(array $row, PhoneService $phones, Branch $branch): void
    {
        $customer = Customer::create([
            'organization_id' => $branch->organization_id,
             'is_active' => true,

        ]);

        // أنشئ Employee المرتبط (الهوية/الاعتماد)
        $name     = data_get($row, 'name');
        $username = data_get($row, 'username');
        $email    = data_get($row, 'email');

        // قيم افتراضية آمنة لو القيم ناقصة
        if (!$username && $email) {
            $username = strstr($email, '@', true) ?: $email;
        }
        if (!$name && $username) {
            $name = $username;
        }

        $customer->employee()->create([
            'name'     => $name,
            'username' => $username,
            'email'    => $email,
            'password' => !empty($row['password'])
                ? bcrypt((string) $row['password'])
                : bcrypt(str()->random(12)),
            'type'     => 'customer',
            'is_active' => true
        ]);

        // اربط العميل بالفرع
        $branch->customers()->syncWithoutDetaching([$customer->id]);

        // أضف الهواتف (متخزنة على Customer حسب Trait HasPhones)
        $phonesData = data_get($row, 'phones', []);
        if (!empty($phonesData)) {
            $phones->addMany($customer, $phonesData);
            $this->ensurePrimaryPhone($customer);
        }
    }


    private function ensurePrimaryPhone(Customer $customer): void
    {
        if (!$customer->phones()->where('is_primary', true)->exists()) {
            $firstId = $customer->phones()->value('id');
            if ($firstId) {
                $customer->phones()->update(['is_primary' => false]);
                $customer->phones()->whereKey($firstId)->update(['is_primary' => true]);
            }
        }
    }

}