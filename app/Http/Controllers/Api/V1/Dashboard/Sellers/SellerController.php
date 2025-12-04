<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Sellers;

use App\Actions\Auth\IssueTempPassword;
use App\Actions\Branches\ReplaceBranchesAssignments;
use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Sellers\StoreSellerRequest;
use App\Http\Requests\V1\Sellers\UpdateSellerRequest;
use App\Http\Resources\V1\Sellers\SellerResource;
use App\Models\Seller;
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Delete\SellerDeletionService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SellerController extends Controller
{
    public function __construct(
        private readonly SellerDeletionService $deletionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('seller-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $sellers = Seller::query()
            ->with(['phones', 'employee', 'branches'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.index'),
            null,
            SellerResource::collection($sellers),
            200
        );
    }

    public function show(Request $request, Seller $seller): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('seller-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $seller->load(['phones', 'employee', 'branches']);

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
        if (! $request->user()->hasPermissionTo('seller-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $seller = DB::transaction(function () use ($request, $phones) {
            $password = Str::password(8);
            $seller = Seller::create([
                'is_active' => true,
            ]);

            $employee = $seller->employee()->create([
                'name' => $request->string('name'),
                'username' => $request->string('email'),
                'email' => $request->string('email'),
                'password' => bcrypt($password),
                'type' => 'seller',
                'is_active' => true,
            ]);

            // Send temporary password notification
            $employee->notify(new TempPasswordNotification(
                plainPassword: $password,
                subject: __('sellers.mail.subject') ?? 'تفاصيل حساب البائع',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('sellers.mail.subject') ?? 'تفاصيل حساب البائع']
            ));

            $phones->addMany($seller, $request->phones ?? []);

            if ($request->filled('branch_ids') && method_exists($seller, 'branches')) {
                $attachPayload = collect($request->input('branch_ids', []))
                    ->mapWithKeys(fn ($id) => [$id => [
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                    ]])->all();
                $seller->branches()->syncWithoutDetaching($attachPayload);
            }

            return $seller->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.index'),
            null,
            new SellerResource($seller),
            200
        );
    }

    public function update(Seller $seller, UpdateSellerRequest $request, PhoneService $phones, ReplaceBranchesAssignments $replaceBranchesAssignments): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('seller-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $seller = DB::transaction(function () use ($seller, $request, $phones, $replaceBranchesAssignments) {
            $payload = $request->safe()->only(['name', 'email']);

            if ($seller->employee) {
                $seller->employee->update([
                    'name' => $payload['name'] ?? $seller->employee->name,
                    'email' => $payload['email'] ?? $seller->employee->email,
                    'username' => $payload['email'] ?? $seller->employee->email,
                ]);
            }

            if ($request->has('phones')) {
                $seller->phones()->delete();

                $phonesData = $request->validated('phones', []);
                $phones->addMany($seller, $phonesData);
                if (! $seller->phones()->where('is_primary', true)->exists()) {
                    $firstId = $seller->phones()->value('id');
                    if ($firstId) {
                        $seller->phones()->update(['is_primary' => false]);
                        $seller->phones()->whereKey($firstId)->update(['is_primary' => true]);
                    }
                }
            }

            if ($request->has('branch_ids')) {
                $replaceBranchesAssignments($seller, $request->input('branch_ids', []));
            }

            return $seller->load(['phones', 'employee']);
        });

        return $this->apiResponse(
            'success Data return',
            __('sellers.responses.update'),
            null,
            new SellerResource($seller),
            200
        );
    }

    public function updateStatus(Request $request, Seller $seller, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('seller-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        if ($seller->employee) {
            $toggle->toggle($seller->employee, $value);
        }
        $toggle->toggle($seller, $value);

        $current = (bool) $seller->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new SellerResource($seller->fresh(['employee'])),
            200
        );
    }

    public function sendPassword(Seller $seller, IssueTempPassword $issue): JsonResponse
    {
        if (! $seller->employee) {
            return $this->apiResponse(
                'fail Data return',
                'Seller has no associated employee account',
                null,
                new SellerResource($seller),
                422
            );
        }

        try {
            $issue(
                userLike: $seller->employee,
                subject: __('sellers.mail.subject') ?? 'تفاصيل حساب البائع',
                bladeView: 'emails.auth.temp-password',
                extra: ['subject' => __('sellers.mail.subject') ?? 'تفاصيل حساب البائع'],
                length: 10
            );

            return $this->apiResponse(
                'success Data return',
                __('sellers.responses.update'),
                null,
                new SellerResource($seller->fresh(['employee'])),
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

    public function destroy(Request $request, Seller $seller): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('seller-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        try {
            $this->deletionService->delete($seller);

            return $this->apiResponse(
                'success',
                __('sellers.responses.delete'),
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
