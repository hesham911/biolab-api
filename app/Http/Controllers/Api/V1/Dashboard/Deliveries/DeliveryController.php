<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Deliveries;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Deliveries\StoreDeliveryRequest;
use App\Http\Requests\V1\Deliveries\UpdateDeliveryRequest;
use App\Http\Resources\V1\Deliveries\DeliveryResource;
use App\Models\Delivery;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DeliveryController extends Controller
{
    public function index(): JsonResponse
    {
        $deliveries = Delivery::query()
            ->with(['phones'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.index'),
            null,
            DeliveryResource::collection($deliveries),
            200
        );
    }

    public function show(Delivery $delivery): JsonResponse
    {
        $data = $delivery->load(['phones','branches']);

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
        $delivery = Delivery::firstOrCreate(
            ['email' => $request->input('email')],
            [
                'name' => $request->string('name'),
                'password' => bcrypt(Str::password(8)),
                'is_active' => true,
            ]
        );

        $phones->addMany($delivery, $request->phones ?? []);

        if ($request->filled('branch_ids') && method_exists($delivery, 'branches')) {
            $attachPayload = collect($request->input('branch_ids', []))
                ->mapWithKeys(fn ($id) => [$id => [
                    'is_primary'  => false,
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]])->all();
            $delivery->branches()->syncWithoutDetaching($attachPayload);
        }

        $data = $delivery->load(['phones']);
        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.index'),
            null,
            new DeliveryResource($data),
            200
        );
    }

    public function update(Delivery $delivery, UpdateDeliveryRequest $request, PhoneService $phones): JsonResponse
    {
        $delivery = DB::transaction(function () use ($delivery, $request, $phones) {

            $payload = $request->safe()->only(['name', 'email']);

            $delivery->update($payload);

            if ($request->has('phones')) {
                $delivery->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($delivery, $phonesData);
                if (!$delivery->phones()->where('is_primary', true)->exists()) {
                    $firstId = $delivery->phones()->value('id');
                    if ($firstId) {
                        $delivery->phones()->update(['is_primary' => false]);
                        $delivery->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            return $delivery->load(['phones']);
        });

        return $this->apiResponse(
            'success Data return',
            __('deliveries.responses.update'),
            null,
            new DeliveryResource($delivery),
            200
        );
    }

    public function updateStatus(Delivery $delivery, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($delivery, $value);
        $current = (bool) $delivery->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new DeliveryResource($delivery->fresh()),
            200
        );
    }

    public function sendPassword(Delivery $delivery, IssueTempPassword $issue): JsonResponse
    {
        try {
            $issue(
                userLike:  $delivery,
                subject:   __('deliveries.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra:     ['subject' => __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس'],
                length:    10
            );

            return $this->apiResponse(
                'success Data return',
                __('deliveries.responses.update'),
                null,
                new DeliveryResource($delivery->fresh()),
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

}
