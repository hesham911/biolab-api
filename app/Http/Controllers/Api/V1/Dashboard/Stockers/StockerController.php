<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Stockers;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\Branches\ReplaceBranchesAssignments;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Stockers\StoreStockerRequest;
use App\Http\Requests\V1\Stockers\UpdateStockerRequest;
use App\Http\Resources\V1\Stockers\StockerResource;
use App\Models\Stocker;
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Delete\StockerDeletionService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StockerController extends Controller
{
    public function __construct(
        private readonly StockerDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('stocker-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $stockers = Stocker::query()
            ->with(['phones', 'employee', 'branches'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.index'),
            null,
            StockerResource::collection($stockers),
            200
        );
    }

    public function show(Request $request, Stocker $stocker): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('stocker-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $stocker->load(['phones', 'employee', 'branches']);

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
        if (! $request->user()->hasPermissionTo('stocker-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $stocker = DB::transaction(function () use ($request, $phones) {
            $password = Str::password(8);
            $stocker = Stocker::create([
                'is_active' => true,
            ]);

            $employee = $stocker->employee()->create([
                'name' => $request->string('name'),
                'username' => $request->string('email'),
                'email' => $request->string('email'),
                'password' => bcrypt($password),
                'type' => 'stocker',
                'is_active' => true,
            ]);

            // Send temporary password notification
            $employee->notify(new TempPasswordNotification(
                plainPassword: $password,
                subject: __('stockers.mail.subject') ?? 'تفاصيل حساب المخزن',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('stockers.mail.subject') ?? 'تفاصيل حساب المخزن']
            ));

            $phones->addMany($stocker, $request->phones ?? []);

            if ($request->filled('branch_ids') && method_exists($stocker, 'branches')) {
                $attachPayload = collect($request->input('branch_ids', []))
                    ->mapWithKeys(fn ($id) => [$id => [
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                    ]])->all();
                $stocker->branches()->syncWithoutDetaching($attachPayload);
            }

            return $stocker->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.index'),
            null,
            new StockerResource($stocker),
            200
        );
    }

    public function update(Stocker $stocker, UpdateStockerRequest $request, PhoneService $phones, ReplaceBranchesAssignments $replaceBranchesAssignments): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('stocker-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $stocker = DB::transaction(function () use ($stocker, $request, $phones, $replaceBranchesAssignments) {
            $payload = $request->safe()->only(['name', 'email']);

            if ($stocker->employee) {
                $stocker->employee->update([
                    'name' => $payload['name'] ?? $stocker->employee->name,
                    'email' => $payload['email'] ?? $stocker->employee->email,
                    'username' => $payload['email'] ?? $stocker->employee->email,
                ]);
            }

            if ($request->has('phones')) {
                $stocker->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($stocker, $phonesData);
                if (! $stocker->phones()->where('is_primary', true)->exists()) {
                    $firstId = $stocker->phones()->value('id');
                    if ($firstId) {
                        $stocker->phones()->update(['is_primary' => false]);
                        $stocker->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }
            if ($request->has('branch_ids')) {
                $replaceBranchesAssignments($stocker, $request->input('branch_ids', []));
            }

            return $stocker->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('stockers.responses.update'),
            null,
            new StockerResource($stocker),
            200
        );
    }

    public function updateStatus(Request $request, Stocker $stocker, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('stocker-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        if ($stocker->employee) {
            $toggle->toggle($stocker->employee, $value);
        }
        $toggle->toggle($stocker, $value);

        $current = (bool) $stocker->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new StockerResource($stocker->fresh(['employee'])),
            200
        );
    }

    public function sendPassword(Stocker $stocker, IssueTempPassword $issue): JsonResponse
    {
        if (! $stocker->employee) {
            return $this->apiResponse(
                'fail Data return',
                'Stocker has no associated employee account',
                null,
                new StockerResource($stocker),
                422
            );
        }

        try {
            $issue(
                userLike: $stocker->employee,
                subject: __('stockers.mail.subject') ?? 'تفاصيل حساب المخزن',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('stockers.mail.subject') ?? 'تفاصيل حساب المخزن'],
                length: 10
            );

            return $this->apiResponse(
                'success Data return',
                __('stockers.responses.update'),
                null,
                new StockerResource($stocker->fresh(['employee'])),
                200
            );
        } catch (\Throwable $e) {
            report($e);
            Log::error('IssueTempPassword failed', ['error' => $e]);

            return $this->apiResponse(
                'fail Data return',
                __('stockers.responses.un-send-password'),
                null,
                new StockerResource($stocker),
                200
            );
        }
    }

    public function destroy(Request $request, Stocker $stocker): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('stocker-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        try {
            $this->deletionService->delete($stocker);

            return $this->apiResponse(
                'success',
                __('stockers.responses.delete'),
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
