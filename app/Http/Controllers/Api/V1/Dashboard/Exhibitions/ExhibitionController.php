<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Exhibitions;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\Branches\ReplaceBranchesAssignments;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Exhibitions\StoreExhibitionRequest;
use App\Http\Requests\V1\Exhibitions\UpdateExhibitionRequest;
use App\Http\Resources\V1\Exhibitions\ExhibitionResource;
use App\Models\Exhibition;
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Delete\ExhibitionDeletionService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExhibitionController extends Controller
{
    public function __construct(
        private readonly ExhibitionDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('exhibition-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $exhibitions = Exhibition::query()
            ->with(['phones', 'employee', 'branches'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('exhibitions.responses.index'),
            null,
            ExhibitionResource::collection($exhibitions),
            200
        );
    }

    public function show(Request $request, Exhibition $exhibition): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('exhibition-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $exhibition->load(['phones', 'employee', 'branches']);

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
        if (! $request->user()->hasPermissionTo('exhibition-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $exhibition = DB::transaction(function () use ($request, $phones) {
            $password = Str::password(8);
            $exhibition = Exhibition::create([
                'is_active' => true,
            ]);

            $employee = $exhibition->employee()->create([
                'name' => $request->string('name'),
                'username' => $request->string('email'),
                'email' => $request->string('email'),
                'password' => bcrypt($password),
                'type' => 'exhibition',
                'is_active' => true,
            ]);

            // Send temporary password notification
            $employee->notify(new TempPasswordNotification(
                plainPassword: $password,
                subject: __('exhibitions.mail.subject') ?? 'تفاصيل حساب المعرض',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('exhibitions.mail.subject') ?? 'تفاصيل حساب المعرض']
            ));

            $phones->addMany($exhibition, $request->phones ?? []);

            if ($request->filled('branch_ids') && method_exists($exhibition, 'branches')) {
                $attachPayload = collect($request->input('branch_ids', []))
                    ->mapWithKeys(fn ($id) => [$id => [
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                    ]])->all();
                $exhibition->branches()->syncWithoutDetaching($attachPayload);
            }

            return $exhibition->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('exhibitions.responses.index'),
            null,
            new ExhibitionResource($exhibition),
            200
        );
    }

    public function update(Exhibition $exhibition, UpdateExhibitionRequest $request, PhoneService $phones, ReplaceBranchesAssignments $replaceBranchesAssignments): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('exhibition-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $exhibition = DB::transaction(function () use ($exhibition, $request, $phones, $replaceBranchesAssignments) {
            $payload = $request->safe()->only(['name', 'email']);

            if ($exhibition->employee) {
                $exhibition->employee->update([
                    'name' => $payload['name'] ?? $exhibition->employee->name,
                    'email' => $payload['email'] ?? $exhibition->employee->email,
                    'username' => $payload['email'] ?? $exhibition->employee->email,
                ]);
            }

            if ($request->has('phones')) {
                $exhibition->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($exhibition, $phonesData);
                if (! $exhibition->phones()->where('is_primary', true)->exists()) {
                    $firstId = $exhibition->phones()->value('id');
                    if ($firstId) {
                        $exhibition->phones()->update(['is_primary' => false]);
                        $exhibition->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }
            if ($request->has('branch_ids')) {
                $replaceBranchesAssignments($exhibition, $request->input('branch_ids', []));
            }

            return $exhibition->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('exhibitions.responses.update'),
            null,
            new ExhibitionResource($exhibition),
            200
        );
    }

    public function updateStatus(Request $request, Exhibition $exhibition, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('exhibition-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        if ($exhibition->employee) {
            $toggle->toggle($exhibition->employee, $value);
        }
        $toggle->toggle($exhibition, $value);

        $current = (bool) $exhibition->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new ExhibitionResource($exhibition->fresh(['employee'])),
            200
        );
    }

    public function sendPassword(Exhibition $exhibition, IssueTempPassword $issue): JsonResponse
    {
        if (! $exhibition->employee) {
            return $this->apiResponse(
                'fail Data return',
                'Exhibition has no associated employee account',
                null,
                new ExhibitionResource($exhibition),
                422
            );
        }

        try {
            $issue(
                userLike: $exhibition->employee,
                subject: __('exhibitions.mail.subject') ?? 'تفاصيل حساب المعرض',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('exhibitions.mail.subject') ?? 'تفاصيل حساب المعرض'],
                length: 10
            );

            return $this->apiResponse(
                'success Data return',
                __('exhibitions.responses.update'),
                null,
                new ExhibitionResource($exhibition->fresh(['employee'])),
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

    public function destroy(Request $request, Exhibition $exhibition): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('exhibition-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        try {
            $this->deletionService->delete($exhibition);

            return $this->apiResponse(
                'success',
                __('exhibitions.responses.delete'),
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
