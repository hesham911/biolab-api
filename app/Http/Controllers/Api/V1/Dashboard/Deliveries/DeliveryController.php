<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Deliveries;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\Branches\ReplaceBranchesAssignments;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Deliveries\StoreDeliveryRequest;
use App\Http\Requests\V1\Deliveries\UpdateDeliveryRequest;
use App\Http\Resources\V1\Deliveries\DeliveryResource;
use App\Models\Delivery;
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Delete\DeliveryDeletionService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly DeliveryDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('delivery-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $deliveries = Delivery::query()
            ->with(['phones', 'employee', 'branches'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.index'),
            null,
            DeliveryResource::collection($deliveries),
            200
        );
    }

    public function show(Request $request, Delivery $delivery): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('delivery-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $delivery->load(['phones', 'employee', 'branches']);

        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.show'),
            null,
            new DeliveryResource($data),
            200
        );
    }

    public function store(StoreDeliveryRequest $request, PhoneService $phones): \Illuminate\Http\JsonResponse
    {
        if (! $request->user()->hasPermissionTo('delivery-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $delivery = DB::transaction(function () use ($request, $phones) {
            $password = Str::password(8);
            $delivery = Delivery::create([
                'is_active' => true,
            ]);

            $employee = $delivery->employee()->create([
                'name' => $request->string('name'),
                'username' => $request->string('email'),
                'email' => $request->string('email'),
                'password' => bcrypt($password),
                'type' => 'delivery',
                'is_active' => true,
            ]);

            // Send temporary password notification
            $employee->notify(new TempPasswordNotification(
                plainPassword: $password,
                subject: __('deliveries.mail.subject') ?? 'تفاصيل حساب المندوب',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('deliveries.mail.subject') ?? 'تفاصيل حساب المندوب']
            ));

            $phones->addMany($delivery, $request->phones ?? []);

            if ($request->filled('branch_ids') && method_exists($delivery, 'branches')) {
                $attachPayload = collect($request->input('branch_ids', []))
                    ->mapWithKeys(fn ($id) => [$id => [
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                    ]])->all();
                $delivery->branches()->syncWithoutDetaching($attachPayload);
            }

            return $delivery->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.index'),
            null,
            new DeliveryResource($delivery),
            200
        );
    }

    public function update(Delivery $delivery, UpdateDeliveryRequest $request, PhoneService $phones, ReplaceBranchesAssignments $replaceBranchesAssignments): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('delivery-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $delivery = DB::transaction(function () use ($delivery, $request, $phones, $replaceBranchesAssignments) {
            $payload = $request->safe()->only(['name', 'email']);

            if ($delivery->employee) {
                $delivery->employee->update([
                    'name' => $payload['name'] ?? $delivery->employee->name,
                    'email' => $payload['email'] ?? $delivery->employee->email,
                    'username' => $payload['email'] ?? $delivery->employee->email,
                ]);
            }

            if ($request->has('phones')) {
                $delivery->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($delivery, $phonesData);
                if (! $delivery->phones()->where('is_primary', true)->exists()) {
                    $firstId = $delivery->phones()->value('id');
                    if ($firstId) {
                        $delivery->phones()->update(['is_primary' => false]);
                        $delivery->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            if ($request->has('branch_ids')) {
                $replaceBranchesAssignments($delivery, $request->input('branch_ids', []));
            }

            return $delivery->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.update'),
            null,
            new DeliveryResource($delivery),
            200
        );
    }

    public function updateStatus(Request $request, Delivery $delivery, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('delivery-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        if ($delivery->employee) {
            $toggle->toggle($delivery->employee, $value);
        }
        $toggle->toggle($delivery, $value);

        $current = (bool) $delivery->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new DeliveryResource($delivery->fresh(['employee'])),
            200
        );
    }

    public function sendPassword(Delivery $delivery, IssueTempPassword $issue): JsonResponse
    {
        if (! $delivery->employee) {
            return $this->apiResponse(
                'fail Data return',
                'Delivery has no associated employee account',
                null,
                new DeliveryResource($delivery),
                422
            );
        }

        try {
            $issue(
                userLike: $delivery->employee,
                subject: __('deliveries.mail.subject') ?? 'تفاصيل حساب المندوب',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('deliveries.mail.subject') ?? 'تفاصيل حساب المندوب'],
                length: 10
            );

            return $this->apiResponse(
                'success Data return',
                __('deliveries.responses.update'),
                null,
                new DeliveryResource($delivery->fresh(['employee'])),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('deliveries.responses.un-send-password'),
                null,
                new DeliveryResource($delivery),
                200
            );
        }
    }

    public function destroy(Request $request, Delivery $delivery): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('delivery-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        try {
            $this->deletionService->delete($delivery);

            return $this->apiResponse(
                'success',
                __('deliveries.responses.delete'),
                null,
                null,
                204
            );
        } catch (\Exception $e) {
            return $this->apiResponse(
                'error',
                $e->getMessage(),
                [$e->getMessage()],
                null,
                409
            );
        }
    }
}
