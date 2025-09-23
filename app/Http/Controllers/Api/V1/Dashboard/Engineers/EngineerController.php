<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Engineers;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\Branches\ReplaceBranchesAssignments;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Engineers\StoreEngineerRequest;
use App\Http\Requests\V1\Engineers\UpdateEngineerRequest;
use App\Http\Resources\V1\Engineers\EngineerResource;
use App\Models\Engineer;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EngineerController extends Controller
{
    public function index(): JsonResponse
    {
        $customers = Engineer::query()
            ->with(['phones'])
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.index'),
            null,
            EngineerResource::collection($customers),
            200
        );
    }

    public function show(Engineer $engineer): JsonResponse
    {
        $data = $engineer->load(['phones','branches']);

        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.show'),
            null,
            new EngineerResource($data),
            200
        );
    }

    public function store(StoreEngineerRequest $request, PhoneService $phones): JsonResponse
    {
        $engineer = Engineer::firstOrCreate(
            ['email' => $request->input('email')],
            [
                'name' => $request->string('name'),
                'password' => bcrypt(Str::password(8)),
                'is_active' => true,
            ]
        );

        $phones->addMany($engineer, $request->phones ?? []);

        if ($request->filled('branch_ids') && method_exists($engineer, 'branches')) {
            $attachPayload = collect($request->input('branch_ids', []))
                ->mapWithKeys(fn ($id) => [$id => [
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                ]])->all();
            $engineer->branches()->syncWithoutDetaching($attachPayload);
        }

        $data = $engineer->load(['phones']);
        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.index'),
            null,
            new EngineerResource($data),
            200
        );
    }

    public function update(Engineer $engineer, UpdateEngineerRequest $request, PhoneService $phones,ReplaceBranchesAssignments $replaceBranchesAssignments): JsonResponse
    {
        $engineer = DB::transaction(function () use ($engineer, $request, $phones,$replaceBranchesAssignments) {

            $payload = $request->safe()->only(['name', 'email']);

            $engineer->update($payload);

            if ($request->has('phones')) {
                $engineer->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($engineer, $phonesData);
                if (!$engineer->phones()->where('is_primary', true)->exists()) {
                    $firstId = $engineer->phones()->value('id');
                    if ($firstId) {
                        $engineer->phones()->update(['is_primary' => false]);
                        $engineer->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            if ($request->has('branch_ids')){
                $replaceBranchesAssignments($engineer, $request->input('branch_ids', []));
            }

            return $engineer->load(['phones']);
        });

        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.update'),
            null,
            new EngineerResource($engineer),
            200
        );
    }

    public function updateStatus(Engineer $engineer, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

        $toggle->toggle($engineer, $value);
        $current = (bool) $engineer->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new EngineerResource($engineer->fresh()),
            200
        );
    }

    public function sendPassword(Engineer $engineer, IssueTempPassword $issue): JsonResponse
    {
        try {
            $issue(
                userLike:  $engineer,
                subject:   __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra:     ['subject' => __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس'],
                length:    10
            );

            return $this->apiResponse(
                'success Data return',
                __('engineers.responses.update'),
                null,
                new EngineerResource($engineer->fresh()),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('engineers.responses.un-send-password'),
                null,
                new EngineerResource($engineer),
                200
            );
        }
    }

}
