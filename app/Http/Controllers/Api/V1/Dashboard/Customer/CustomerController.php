<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Customer;

use App\Actions\ToggleActive;
use App\Events\Api\Customer\CustomerCreate;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Customers\StoreCustomerRequest;
use App\Http\Requests\V1\Customers\UpdateCustomerRequest;
use App\Http\Resources\V1\Customers\CustomerResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    public function index(): JsonResponse
    {
        $customers = Customer::query()
            ->with(['phones'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('customers.responses.index'),
            null,
            CustomerResource::collection($customers),
            200
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        $data = $customer->load(['phones','branches']);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.show'),
            null,
            new CustomerResource($data),
            200
        );
    }

    public function storeBarBranch(Branch $branch,StoreCustomerRequest $request, PhoneService $phones): JsonResponse
    {
       $customer = Customer::firstOrCreate(
           ['email' => $request->input('email')],
           [
               'organization_id' => $branch->organization_id,
               'name' => $request->string('name'),
               'password' => bcrypt(Str::password(8)),
               'type' => 'employee',
               'is_active' => true,
           ]
       );

        $phones->addMany($customer, $request->phones ?? []);
        $branch->customers()->syncWithoutDetaching([$customer->id]);
        $data = $customer->load(['phones']);
        return $this->apiResponse(
            'success Data return',
            __('customers.responses.index'),
            null,
            new CustomerResource($data),
            200
        );
    }

    public function updateBarBranch(Customer $customer, UpdateCustomerRequest $request, PhoneService $phones): JsonResponse
    {
        $customer = DB::transaction(function () use ($customer, $request, $phones) {
            // حدّث الحقول المسموح بها فقط
            $payload = $request->safe()->only(['name', 'email']);

            $customer->update($payload);

            if ($request->has('phones')) {
                $customer->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($customer, $phonesData);
                if (!$customer->phones()->where('is_primary', true)->exists()) {
                    $firstId = $customer->phones()->value('id');
                    if ($firstId) {
                        $customer->phones()->update(['is_primary' => false]);
                        $customer->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            return $customer->load(['phones']);
        });

        return $this->apiResponse(
            'success Data return',
            __('customers.responses.update'),
            null,
            new CustomerResource($customer),
            200
        );
    }

    public function updateStatus(Customer $customer, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($customer, $value);
        $current = (bool) $customer->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new CustomerResource($customer->fresh()),
            200
        );
    }

    public function sendPassword(Customer $customer): JsonResponse
    {
        $rand = Str::random(8);
        $password = Hash::make($rand);

       $updated = $customer->update(['password' => $password]);
        if ($updated){
            try {
                event(new CustomerCreate($customer,$rand));

            }catch (\Throwable $e){
                report($e);
                Log::error('can\'t fire event CustomerCreate',['error' => $e]);
                return $this->apiResponse(
                    'fail Data return',
                    __('customers.responses.un-send-password'),
                    null,
                    new CustomerResource($customer),
                    200
                );
            }

            return $this->apiResponse(
                'success Data return',
                __('customers.responses.update'),
                null,
                new CustomerResource($customer->refresh()),
                200
            );
        }else{
            return $this->apiResponse(
                'fail Data return',
                __('customers.responses.un-send-password'),
                null,
                new CustomerResource($customer),
                200
            );
        }

    }

}
