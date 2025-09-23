<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Stockers;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Stockers\StoreStockerRequest;
use App\Http\Requests\V1\Stockers\UpdateStockerRequest;
use App\Http\Resources\V1\Stockers\StockerResource;
use App\Models\Stocker;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StockerController extends Controller
{
    public function index(): JsonResponse
    {
        $stockers = Stocker::query()
            ->with(['phones'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.index'),
            null,
            StockerResource::collection($stockers),
            200
        );
    }

    public function show(Stocker $stocker): JsonResponse
    {
        $data = $stocker->load(['phones','branches']);

        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.show'),
            null,
            new StockerResource($data),
            200
        );
    }

    public function store(StoreStockerRequest $request, PhoneService $phones): \Illuminate\Http\JsonResponse
    {
        $stocker = Stocker::firstOrCreate(
            ['email' => $request->input('email')],
            [
                'name' => $request->string('name'),
                'password' => bcrypt(Str::password(8)),
                'is_active' => true,
            ]
        );

        $phones->addMany($stocker, $request->phones ?? []);
        if ($request->filled('branch_ids') && method_exists($stocker, 'branches')) {
            $attachPayload = collect($request->input('branch_ids', []))
                ->mapWithKeys(fn ($id) => [$id => [
                    'is_primary'  => false,
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]])->all();
            $stocker->branches()->syncWithoutDetaching($attachPayload);
        }
        $data = $stocker->load(['phones']);
        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.index'),
            null,
            new StockerResource($data),
            200
        );
    }

    public function update(Stocker $stocker, UpdateStockerRequest $request, PhoneService $phones): JsonResponse
    {
        $stocker = DB::transaction(function () use ($stocker, $request, $phones) {

            $payload = $request->safe()->only(['name', 'email']);

            $stocker->update($payload);

            if ($request->has('phones')) {
                $stocker->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($stocker, $phonesData);
                if (!$stocker->phones()->where('is_primary', true)->exists()) {
                    $firstId = $stocker->phones()->value('id');
                    if ($firstId) {
                        $stocker->phones()->update(['is_primary' => false]);
                        $stocker->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            return $stocker->load(['phones']);
        });

        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.update'),
            null,
            new StockerResource($stocker),
            200
        );
    }

    public function updateStatus(Stocker $stocker, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($stocker, $value);
        $current = (bool) $stocker->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new StockerResource($stocker->fresh()),
            200
        );
    }

    public function sendPassword(Stocker $stocker, IssueTempPassword $issue): JsonResponse
    {
        try {
            $issue(
                userLike:  $stocker,
                subject:   __('stockers.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra:     ['subject' => __('stockers.mail.subject') ?? 'تفاصيل حساب المهندس'],
                length:    10
            );

            return $this->apiResponse(
                'success Data return',
                __('stockers.responses.update'),
                null,
                new StockerResource($stocker->fresh()),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('sellers.responses.un-send-password'),
                null,
                new StockerResource($stocker),
                200
            );
        }
    }

}
