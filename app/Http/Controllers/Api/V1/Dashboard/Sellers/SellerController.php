<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Sellers;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Sellers\StoreSellerRequest;
use App\Http\Requests\V1\Sellers\UpdateSellerRequest;
use App\Http\Resources\V1\Sellers\SellerResource;
use App\Models\Seller;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SellerController extends Controller
{
    public function index(): JsonResponse
    {
        $sellers = Seller::query()
            ->with(['phones'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.index'),
            null,
            SellerResource::collection($sellers),
            200
        );
    }

    public function show(Seller $seller): JsonResponse
    {
        $data = $seller->load(['phones','branches']);

        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.show'),
            null,
            new SellerResource($data),
            200
        );
    }

    public function store(StoreSellerRequest $request, PhoneService $phones): \Illuminate\Http\JsonResponse
    {
        $seller = Seller::firstOrCreate(
            ['email' => $request->input('email')],
            [
                'name' => $request->string('name'),
                'password' => bcrypt(Str::password(8)),
                'is_active' => true,
            ]
        );

        $phones->addMany($seller, $request->phones ?? []);

        if ($request->filled('branch_ids') && method_exists($seller, 'branches')) {
            $attachPayload = collect($request->input('branch_ids', []))
                ->mapWithKeys(fn ($id) => [$id => [
                    'is_primary'  => false,
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]])->all();
            $seller->branches()->syncWithoutDetaching($attachPayload);
        }
        $data = $seller->load(['phones']);
        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.index'),
            null,
            new SellerResource($data),
            200
        );
    }

    public function update(Seller $seller, UpdateSellerRequest $request, PhoneService $phones): JsonResponse
    {
        $seller = DB::transaction(function () use ($seller, $request, $phones) {

            $payload = $request->safe()->only(['name', 'email']);

            $seller->update($payload);

            if ($request->has('phones')) {
                $seller->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($seller, $phonesData);
                if (!$seller->phones()->where('is_primary', true)->exists()) {
                    $firstId = $seller->phones()->value('id');
                    if ($firstId) {
                        $seller->phones()->update(['is_primary' => false]);
                        $seller->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            return $seller->load(['phones']);
        });

        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.update'),
            null,
            new SellerResource($seller),
            200
        );
    }

    public function updateStatus(Seller $seller, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($seller, $value);
        $current = (bool) $seller->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new SellerResource($seller->fresh()),
            200
        );
    }

    public function sendPassword(Seller $seller, IssueTempPassword $issue): JsonResponse
    {
        try {
            $issue(
                userLike:  $seller,
                subject:   __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra:     ['subject' => __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس'],
                length:    10
            );

            return $this->apiResponse(
                'success Data return',
                __('sellers.responses.update'),
                null,
                new SellerResource($seller->fresh()),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('sellers.responses.un-send-password'),
                null,
                new SellerResource($seller),
                200
            );
        }
    }

}
