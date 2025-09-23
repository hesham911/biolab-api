<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Exhibitions;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Exhibitions\StoreExhibitionRequest;
use App\Http\Requests\V1\Exhibitions\UpdateExhibitionRequest;
use App\Http\Resources\V1\Exhibitions\ExhibitionResource;
use App\Models\Exhibition;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExhibitionController extends Controller
{
    public function index(): JsonResponse
    {
        $exhibitions = Exhibition::query()
            ->with(['phones'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('Exhibitions.responses.index'),
            null,
            ExhibitionResource::collection($exhibitions),
            200
        );
    }

    public function show(Exhibition $exhibition): JsonResponse
    {
        $data = $exhibition->load(['phones','branches']);

        return $this->apiResponse(
            'success Data return',
            __('exhibitions.responses.show'),
            null,
            new ExhibitionResource($data),
            200
        );
    }

    public function store(StoreExhibitionRequest $request, PhoneService $phones): \Illuminate\Http\JsonResponse
    {
        $exhibition = Exhibition::firstOrCreate(
            ['email' => $request->input('email')],
            [
                'name' => $request->string('name'),
                'password' => bcrypt(Str::password(8)),
                'is_active' => true,
            ]
        );

        $phones->addMany($exhibition, $request->phones ?? []);

        if ($request->filled('branch_ids') && method_exists($exhibition, 'branches')) {
            $attachPayload = collect($request->input('branch_ids', []))
                ->mapWithKeys(fn ($id) => [$id => [
                    'is_primary'  => false,
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]])->all();
            $exhibition->branches()->syncWithoutDetaching($attachPayload);
        }
        $data = $exhibition->load(['phones']);
        return $this->apiResponse(
            'success Data return',
            __('exhibitions.responses.index'),
            null,
            new ExhibitionResource($data),
            200
        );
    }

    public function update(Exhibition $exhibition, UpdateExhibitionRequest $request, PhoneService $phones): JsonResponse
    {
        $exhibition = DB::transaction(function () use ($exhibition, $request, $phones) {

            $payload = $request->safe()->only(['name', 'email']);

            $exhibition->update($payload);

            if ($request->has('phones')) {
                $exhibition->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($exhibition, $phonesData);
                if (!$exhibition->phones()->where('is_primary', true)->exists()) {
                    $firstId = $exhibition->phones()->value('id');
                    if ($firstId) {
                        $exhibition->phones()->update(['is_primary' => false]);
                        $exhibition->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            return $exhibition->load(['phones']);
        });

        return $this->apiResponse(
            'success Data return',
            __('exhibitions.responses.update'),
            null,
            new ExhibitionResource($exhibition),
            200
        );
    }

    public function updateStatus(Exhibition $exhibition, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($exhibition, $value);
        $current = (bool) $exhibition->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new ExhibitionResource($exhibition->fresh()),
            200
        );
    }

    public function sendPassword(Exhibition $exhibition, IssueTempPassword $issue): JsonResponse
    {
        try {
            $issue(
                userLike:  $exhibition,
                subject:   __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra:     ['subject' => __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس'],
                length:    10
            );

            return $this->apiResponse(
                'success Data return',
                __('exhibitions.responses.update'),
                null,
                new ExhibitionResource($exhibition->fresh()),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('exhibitions.responses.un-send-password'),
                null,
                new ExhibitionResource($exhibition),
                200
            );
        }
    }

}
