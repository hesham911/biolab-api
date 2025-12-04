<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Customer;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Customers\StoreCustomerRequest;
use App\Http\Requests\V1\Customers\UpdateCustomerRequest;
use App\Http\Resources\V1\Customers\CustomerResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Delete\CustomerDeletionService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('customer-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $customers = Customer::query()
            ->with(['phones', 'employee'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('customers.responses.index'),
            null,
            CustomerResource::collection($customers),
            200
        );
    }

    public function show(Request $request, Customer $customer): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('customer-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $customer->load(['phones', 'branches', 'employee']);

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.show'),
            null,
            new CustomerResource($data),
            200
        );
    }

    public function storeBarBranch(Branch $branch, StoreCustomerRequest $request, PhoneService $phones): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('customer-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $customer = DB::transaction(function () use ($branch, $request, $phones) {
            $password = Str::password(8);
            $customer = Customer::create([
                'organization_id' => $branch->organization_id,
                'type' => 'employee',
                'is_active' => true,
            ]);

            $employee = $customer->employee()->create([
                'name' => $request->string('name'),
                'username' => $request->string('email'),
                'email' => $request->string('email'),
                'password' => bcrypt($password),
                'type' => 'customer',
                'is_active' => true,
            ]);

            // Send temporary password notification
            $employee->notify(new TempPasswordNotification(
                plainPassword: $password,
                subject: __('customers.mail.subject') ?? 'تفاصيل حساب العميل',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('customers.mail.subject') ?? 'تفاصيل حساب العميل']
            ));

            $phones->addMany($customer, $request->phones ?? []);
            $branch->customers()->syncWithoutDetaching([
                $customer->id => [
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ],
            ]);

            return $customer->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('customers.responses.index'),
            null,
            new CustomerResource($customer),
            200
        );
    }

    public function updateBarBranch(Customer $customer, UpdateCustomerRequest $request, PhoneService $phones): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('customer-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $customer = DB::transaction(function () use ($customer, $request, $phones) {
            $payload = $request->safe()->only(['name', 'email']);

            if ($customer->employee) {
                $customer->employee->update([
                    'name' => $payload['name'] ?? $customer->employee->name,
                    'email' => $payload['email'] ?? $customer->employee->email,
                    'username' => $payload['email'] ?? $customer->employee->email,
                ]);
            }

            if ($request->has('phones')) {
                $customer->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($customer, $phonesData);
                if (! $customer->phones()->where('is_primary', true)->exists()) {
                    $firstId = $customer->phones()->value('id');
                    if ($firstId) {
                        $customer->phones()->update(['is_primary' => false]);
                        $customer->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            return $customer->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('customers.responses.update'),
            null,
            new CustomerResource($customer),
            200
        );
    }

    public function updateStatus(Request $request, Customer $customer, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('customer-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        if ($customer->employee) {
            $toggle->toggle($customer->employee, $value);
        }
        $toggle->toggle($customer, $value);

        $current = (bool) $customer->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new CustomerResource($customer->fresh(['employee'])),
            200
        );
    }

    public function sendPassword(Customer $customer, IssueTempPassword $issue): JsonResponse
    {
        if (! $customer->employee) {
            return $this->apiResponse(
                'fail Data return',
                'Customer has no associated employee account',
                null,
                new CustomerResource($customer),
                422
            );
        }

        try {
            $issue(
                userLike: $customer->employee,
                subject: __('customers.mail.subject') ?? 'تفاصيل حساب العميل',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('customers.mail.subject') ?? 'تفاصيل حساب العميل'],
                length: 10
            );

            return $this->apiResponse(
                'success Data return',
                __('customers.responses.send-password'),
                null,
                new CustomerResource($customer->fresh(['employee'])),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('customers.responses.un-send-password'),
                null,
                new CustomerResource($customer),
                200
            );
        }
    }

    public function destroy(Request $request, Customer $customer): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('customer-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        if (! $this->deletionService->canDelete($customer)) {
            $errors = $this->deletionService->getDeletionErrors($customer);

            return $this->apiResponse(
                'error',
                'لا يمكن حذف العميل',
                $errors,
                null,
                422
            );
        }

        $customer->delete();

        return $this->apiResponse(
            'success Data return',
            __('customers.responses.delete') ?? 'تم الحذف بنجاح',
            null,
            null,
            200
        );
    }
}
