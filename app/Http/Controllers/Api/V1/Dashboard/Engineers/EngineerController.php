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
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Delete\EngineerDeletionService;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EngineerController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
        private readonly EngineerDeletionService $deletionService,
    ) {}

    public function index(\Illuminate\Http\Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('engineer-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $query = Engineer::query()
            ->with(['phones', 'employee', 'branches', 'media'])
            ->orderByDesc('id');

        $query->when($request->has('search'), function ($q) use ($request) {
            $q->whereHas('employee', function ($employeeQuery) use ($request) {
                $employeeQuery->where('name', 'like', "%{$request->search}%");
            });
        });

        $perPageParam = $request->query('per_page', 10);
        if ($perPageParam === 'all') {
            $engineers = $query->get();
        } else {
            $perPage = (int) $perPageParam;
            if ($perPage <= 0) {
                $perPage = 10;
            }
            if ($perPage > 1000) {
                $perPage = 1000;
            }
            $engineers = $query->paginate($perPage);
        }

        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.index'),
            null,
            EngineerResource::collection($engineers),
            200
        );
    }

    public function show(\Illuminate\Http\Request $request, Engineer $engineer): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('engineer-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $engineer->load([
            'phones',
            'employee',
            'branches',
            'media',
        ])->loadCount([
            'tickets as pending_tickets_count' => function ($query) {
                $query->whereIn('status', [
                    \App\Enum\TicketStatusEnum::ASSIGN,
                    \App\Enum\TicketStatusEnum::ACCEPT,
                    \App\Enum\TicketStatusEnum::NEED_SIGNATURE,
                    \App\Enum\TicketStatusEnum::INCOMPLETE,
                ]);
            },
            'tickets as rejected_tickets_count' => function ($query) {
                $query->where('status', \App\Enum\TicketStatusEnum::REJECT);
            },
            'tickets as completed_tickets_count' => function ($query) {
                $query->where('status', \App\Enum\TicketStatusEnum::COMPLETE);
            },
            'tickets as periodic_visits_count' => function ($query) {
                $query->where('type', \App\Enum\TicketTypeEnum::PERIODIC)
                    ->where('status', \App\Enum\TicketStatusEnum::COMPLETE);
            },
        ]);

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
        if (! $request->user()->hasPermissionTo('engineer-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $engineer = DB::transaction(function () use ($request, $phones) {
            // Create engineer record first
            $password = Str::password(8);
            $engineer = Engineer::create([
                'is_active' => true,
            ]);

            // Create associated employee record
            $employee = $engineer->employee()->create([
                'name' => $request->string('name'),
                'username' => $request->string('username'),
                'email' => $request->string('email'),
                'password' => bcrypt($password),
                'type' => 'engineer',
                'is_active' => true,
            ]);

            // Send temporary password notification
            $employee->notify(new TempPasswordNotification(
                plainPassword: $password,
                subject: __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس']
            ));

            $phones->addMany($engineer, $request->phones ?? []);

            if ($request->filled('branch_ids') && method_exists($engineer, 'branches')) {
                $attachPayload = collect($request->input('branch_ids', []))
                    ->mapWithKeys(fn ($id) => [$id => [
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                    ]])->all();
                $engineer->branches()->syncWithoutDetaching($attachPayload);
            }

            if ($request->hasFile('image')) {
                $this->uploader->handle(
                    model: $engineer,
                    file: $request->file('image')
                );
            }

            return $engineer->load(['phones', 'employee', 'branches', 'media']);
        });

        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.index'),
            null,
            new EngineerResource($engineer),
            200
        );
    }

    public function update(Engineer $engineer, UpdateEngineerRequest $request, PhoneService $phones, ReplaceBranchesAssignments $replaceBranchesAssignments): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('engineer-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $engineer = DB::transaction(function () use ($engineer, $request, $phones, $replaceBranchesAssignments) {
            $payload = $request->safe()->only(['name', 'email', 'username']);

            // Update employee record
            if ($engineer->employee) {
                $engineer->employee->update([
                    'name' => $payload['name'] ?? $engineer->employee->name,
                    'email' => $payload['email'] ?? $engineer->employee->email,
                    'username' => $payload['username'] ?? $engineer->employee->username,
                ]);
            } else {
                $engineer->employee()->create([
                    'name' => $payload['name'] ?? $engineer->employee->name,
                    'email' => $payload['email'] ?? $engineer->employee->email,
                    'username' => $payload['username'] ?? $engineer->employee->username,
                    'password' => bcrypt(Str::random(8)),
                ]);
            }

            if ($request->has('phones')) {
                $engineer->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($engineer, $phonesData);
                if (! $engineer->phones()->where('is_primary', true)->exists()) {
                    $firstId = $engineer->phones()->value('id');
                    if ($firstId) {
                        $engineer->phones()->update(['is_primary' => false]);
                        $engineer->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            if ($request->has('branch_ids')) {
                $replaceBranchesAssignments($engineer, $request->input('branch_ids', []));
            }

            if ($request->hasFile('image')) {
                $this->updater->handle(
                    model: $engineer,
                    file: $request->file('image'),
                    collection: config('media.defaults.collection', 'images'),
                    replaceMediaId: $request->integer('media_id') ?: null
                );
            }

            return $engineer->load(['phones', 'employee', 'branches', 'media']);
        });

        return $this->apiResponse(
            'success Data return',
            __('engineers.responses.update'),
            null,
            new EngineerResource($engineer),
            200
        );
    }

    public function updateStatus(\Illuminate\Http\Request $request, Engineer $engineer, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('engineer-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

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
        if (! $engineer->employee) {
            return $this->apiResponse(
                'fail Data return',
                'Engineer has no associated employee account',
                null,
                new EngineerResource($engineer),
                422
            );
        }

        try {
            $issue(
                userLike: $engineer->employee,
                subject: __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('engineers.mail.subject') ?? 'تفاصيل حساب المهندس'],
                length: 10
            );

            return $this->apiResponse(
                'success Data return',
                __('engineers.responses.send-password'),
                null,
                new EngineerResource($engineer->fresh(['employee'])),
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

    public function destroy(\Illuminate\Http\Request $request, Engineer $engineer): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('engineer-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $this->authorize('delete', $engineer);

        try {
            $this->deletionService->delete($engineer);

            return $this->apiResponse(
                'success',
                __('engineers.responses.delete'),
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
