<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Organizations;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Organizations\StoreOrganizationRequest;
use App\Http\Requests\V1\Organizations\UpdateOrganizationRequest;
use App\Http\Resources\V1\organizations\OrganizationResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\SalesOrder;
use App\Models\TicketReportSignature;
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Contracts\PhoneServiceInterface;
use App\Services\V1\Delete\OrganizationDeletionService;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use App\Support\Geo\TerritoryResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
        private readonly OrganizationDeletionService $deletionService,
    ) {}

    public function index(\Illuminate\Http\Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $query = Organization::query()
            ->with('media')
            ->Clients()
            ->orderByDesc('id');

        $query->when($request->has('search'), function ($q) use ($request) {
            $q->where('name_ar', 'like', "%{$request->search}%")
                ->orWhere('name_en', 'like', "%{$request->search}%");
        });

        $query->when($request->has('type_id'), function ($q) use ($request) {
            $q->where('type_id', $request->integer('type_id'));
        });

        $query->when($request->has('biolab_branch_id'), function ($q) use ($request) {
            $q->whereHas('branches', function ($branchQuery) use ($request) {
                $branchQuery->where('biolab_branch_id', $request->integer('biolab_branch_id'));
            });
        });

        $perPageParam = $request->query('per_page', 10);
        if ($perPageParam === 'all') {
            $organizations = $query->get();
        } else {
            $perPage = (int) $perPageParam;
            if ($perPage <= 0) {
                $perPage = 10;
            }
            if ($perPage > 1000) {
                $perPage = 1000;
            }
            $organizations = $query->paginate($perPage);
        }

        return $this->apiResponse(
            'success Data return',
            __('organizations.responses.index'),
            null,
            OrganizationResource::collection($organizations),
            200
        );
    }

    public function show(\Illuminate\Http\Request $request, Organization $organization): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $organization->load([
            'media',
            'branches.city',
            'branches.state',
            'branches.country',
            'type',
            'customers' => fn ($q) => $q->where('type', 'owner')->with(['phones', 'employee']),

        ]);

        // Add summary for each branch
        if ($data->relationLoaded('branches')) {
            $data->branches->each(function ($branch) {
                $branch->summary = $this->getBranchSummary($branch);
            });
        }

        // Load equipment with analyses
        $data->equipment = $this->getOrganizationEquipment($organization);

        return $this->apiResponse(
            'success Data return',
            __('organizations.responses.show'),
            null,
            new OrganizationResource($data),
            200
        );
    }

    /**
     * Get summary statistics for a branch
     *
     * @return array<string, mixed>
     */
    private function getBranchSummary(Branch $branch): array
    {
        // Get sales orders for this branch with items and product serials
        $salesOrders = SalesOrder::query()
            ->where('branch_id', $branch->id)
            ->with(['items.productSerial.product'])
            ->get();

        // Group orders by product_serial_id and status
        $equipmentOrders = [];
        foreach ($salesOrders as $order) {
            foreach ($order->items as $item) {
                if (! $item->productSerial) {
                    continue;
                }

                $serialId = $item->product_serial_id;
                $status = $order->status->value;

                if (! isset($equipmentOrders[$serialId])) {
                    $equipmentOrders[$serialId] = [
                        'product_serial_id' => $serialId,
                        'serial_number' => $item->productSerial->serial_number ?? null,
                        'display_label' => $item->productSerial?->display_label,
                        'product_name' => $item->productSerial->product->name ?? null,
                        'orders_by_status' => [],
                        'total_orders' => 0,
                    ];
                }

                if (! isset($equipmentOrders[$serialId]['orders_by_status'][$status])) {
                    $equipmentOrders[$serialId]['orders_by_status'][$status] = 0;
                }

                $equipmentOrders[$serialId]['orders_by_status'][$status]++;
                $equipmentOrders[$serialId]['total_orders']++;
            }
        }

        // Get ratings from ticket report signatures
        $ratings = TicketReportSignature::query()
            ->whereHas('ticketVisit.ticket', function ($query) use ($branch) {
                $query->where('assigned_branch_id', $branch->id);
            })
            ->whereNotNull('rating')
            ->get();

        $ratingSummary = [
            'total_ratings' => $ratings->count(),
            'average_rating' => $ratings->count() > 0 ? round($ratings->avg('rating'), 2) : null,
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(function ($rating) use ($ratings) {
                return [$rating => $ratings->where('rating', $rating)->count()];
            })->all(),
        ];

        return [
            'equipment_orders' => array_values($equipmentOrders),
            'rating_summary' => $ratingSummary,
        ];
    }

    /**
     * Get equipment with analyses for organization
     *
     * @return array<int, array<string, mixed>>
     */
    private function getOrganizationEquipment(Organization $organization): array
    {
        $equipment = \App\Models\ProductSerial::query()
            ->where('organization_id', $organization->id)
            ->with([
                'product',
                'branch',
                'tickets' => function ($query) {
                    $query->with([
                        'visits.reportForm',
                        'visits.signatures',
                        'visits.engineer.employee',
                    ])->orderByDesc('created_at');
                },
            ])
            ->get();

        return $equipment->map(function ($serial) {
            $analyses = [];
            foreach ($serial->tickets as $ticket) {
                foreach ($ticket->visits as $visit) {
                    if ($visit->reportForm) {
                        $analyses[] = [
                            'ticket_id' => $ticket->id,
                            'ticket_code' => $ticket->code ?? null,
                            'visit_no' => $visit->visit_no,
                            'visit_date' => $visit->started_at?->toDateString(),
                            'completed_at' => $visit->ended_at?->toDateString(),
                            'engineer_name' => $visit->engineer?->employee?->name ?? null,
                            'job_completed' => $visit->reportForm->job_completed,
                            'instrument_working' => $visit->reportForm->instrument_working,
                            'alarm_code' => $visit->reportForm->alarm_code,
                            'alarm_description' => $visit->reportForm->alarm_description,
                            'action' => $visit->reportForm->action,
                            'actions_taken' => $visit->reportForm->actions_taken ?? [],
                            'materials' => $visit->reportForm->getMaterialsSummary(),
                            'work_summary' => $visit->reportForm->work_summary,
                            'note' => $visit->reportForm->note,
                            'rating' => $visit->signatures->whereNotNull('rating')->first()?->rating ?? null,
                            'rating_note' => $visit->signatures->whereNotNull('rating')->first()?->rating_note ?? null,
                        ];
                    }
                }
            }

            return [
                'id' => $serial->id,
                'serial_number' => $serial->serial_number,
                'display_label' => $serial->display_label,
                'product_name' => $serial->product->name ?? null,
                'product_name_ar' => $serial->product->name_ar ?? null,
                'product_name_en' => $serial->product->name_en ?? null,
                'branch_name' => $serial->branch->name ?? null,
                'branch_name_ar' => $serial->branch->name_ar ?? null,
                'branch_name_en' => $serial->branch->name_en ?? null,
                'status' => $serial->status,
                'warranty_start_at' => $serial->warranty_start_at?->toDateString(),
                'warranty_end_at' => $serial->warranty_end_at?->toDateString(),
                'operating_date' => $serial->operating_date?->toDateString(),
                'total_tickets' => $serial->tickets->count(),
                'analyses' => $analyses,
            ];
        })->toArray();
    }

    public function store(StoreOrganizationRequest $request, PhoneServiceInterface $phones): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $request->validated();

        $org = DB::transaction(function () use ($data, $phones, $request) {
            // 1) إنشاء المنظمة
            $org = Organization::query()->create([
                'name_en' => $data['name_en'],
                'name_ar' => $data['name_ar'],
                'type_id' => $data['type_id'],
                'role' => 'client',
                'is_active' => $data['is_active'] ?? true,
            ]);

            if ($request->hasFile('image')) {
                $this->uploader->handle(
                    model: $org,
                    file: $request->file('image')
                );
            }

            // 2) إنشاء الفرع الرئيسي تلقائياً
            $territory = TerritoryResolver::byCityIdOrFail($data['city_id']);

            Branch::query()->create([
                'organization_id' => $org->id,
                'name_en' => $org->name_en,
                'name_ar' => $org->name_ar,
                'address_en' => $org->name_en,
                'address_ar' => $org->name_ar,
                'latitude' => null,
                'longitude' => null,
                'city_id' => $data['city_id'],
                'state_id' => $territory['state_id'] ?? null,
                'country_id' => $territory['country_id'] ?? null,
                'biolab_branch_id' => $data['biolab_branch_id'] ?? null,
                'is_active' => true,
            ]);

            // 3) إنشاء الـ owner (مدير الجهة) + هواتفه (اختياري)
            if (! empty($data['manager']) &&
                (filled($data['manager']['name'] ?? null) || filled($data['manager']['email'] ?? null))
            ) {
                /** @var Customer $owner */
                $owner = Customer::query()->create([
                    'organization_id' => $org->id,
                    'type' => 'owner',
                    'is_active' => true,
                ]);
                $password = Str::password(8);
                $username = $data['manager']['username'] ?? $data['manager']['email'] ?? null;
                $employee = $owner->employee()->create([
                    'name' => $data['manager']['name'],
                    'username' => $username,
                    'email' => $data['manager']['email'],
                    'password' => $password,
                    'type' => 'customer',
                    'is_active' => true,
                ]);

                $employee->notify(new TempPasswordNotification(
                    plainPassword: $password,
                    subject: __('customers.mail.subject') ?? 'تفاصيل حساب العميل',
                    bladeView: 'emails.auth.temp-password',
                    extra: ['subject' => __('customers.mail.subject') ?? 'تفاصيل حساب العميل']
                ));

                $phones->addMany($owner, $data['manager']['phones'] ?? []);
            }

            return $org->load(['branches', 'type']);
        });

        return $this->apiResponse(
            'success Data return',
            __('organizations.responses.create'),
            null,
            new OrganizationResource($org),
            201
        );
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization, PhoneServiceInterface $phones): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $request->validated();

        $org = DB::transaction(function () use ($data, $organization, $phones, $request) {
            $organization->update(collect($data)->only([
                'name_en', 'name_ar', 'type_id', 'is_active', 'website',
            ])->filter(fn ($v) => ! is_null($v))->all());

            if (array_key_exists('manager', $data) && is_array($data['manager'])) {
                $mgr = $data['manager'];

                /** @var Customer $owner */
                $owner = Customer::query()->firstOrCreate(
                    ['organization_id' => $organization->id, 'type' => 'owner'],
                    ['is_active' => true]
                );

                if (! empty($mgr['name']) || ! empty($mgr['email'])) {
                    $employee = $owner->employee;
                    if (! $employee) {
                        // إنشاء employee جديد
                        $password = Str::password(8);
                        $username = $mgr['username'] ?? $mgr['email'] ?? null;
                        $employee = $owner->employee()->create([
                            'name' => $mgr['name'] ?? 'Owner',
                            'username' => $username,
                            'email' => $mgr['email'] ?? null,
                            'password' => $password,
                            'type' => 'customer',
                            'is_active' => true,
                        ]);
                    } else {
                        // تحديث employee موجود
                        $employee->fill(collect($mgr)->only(['name', 'email'])
                            ->filter(fn ($v) => ! is_null($v))
                            ->all());
                        // تحديث username إذا تم إرساله، وإلا استخدام email كقيمة افتراضية
                        if (array_key_exists('username', $mgr) && filled($mgr['username'])) {
                            $employee->username = $mgr['username'];
                        } elseif (! empty($mgr['email']) && empty($employee->username)) {
                            $employee->username = $mgr['email'];
                        }
                        $employee->save();
                    }
                }

                if (array_key_exists('phones', $mgr)) {
                    $newPhones = is_array($mgr['phones']) ? $mgr['phones'] : [];

                    if (! empty($newPhones)) {

                        try {
                            $owner->phones()->forceDelete();

                            // تنظيف البيانات: إزالة id فقط (country_code سيتم استخراجه تلقائيًا)
                            $cleanedPhones = array_map(function ($phone) {
                                // إزالة id لأننا نحذف كل الأرقام وننشئ أرقام جديدة
                                // التعامل مع id: null, undefined, أو غير موجود
                                if (array_key_exists('id', $phone)) {
                                    unset($phone['id']);
                                }

                                return $phone;
                            }, $newPhones);

                            $phones->addMany($owner, $cleanedPhones);

                            $hasPrimary = $owner->phones()->where('is_primary', true)->exists();
                            if (! $hasPrimary) {
                                $first = $owner->phones()->orderBy('id')->first();
                                if ($first) {
                                    $phones->setPrimary($first);
                                }
                            }
                        } catch (\Exception $exception) {
                            Log::error('error for add phones', [
                                'error' => $exception->getMessage(),
                                'trace' => $exception->getTraceAsString(),
                            ]);
                        }
                    }
                }
            }

            if ($request->hasFile('image')) {
                $this->updater->handle(
                    model: $organization,
                    file: $request->file('image'),
                    collection: config('media.defaults.collection', 'images'),
                    replaceMediaId: $request->integer('media_id') ?: null
                );
            }

            return $organization->load(['branches', 'media', 'type']);
        });

        return $this->apiResponse(
            'success Data return',
            __('organizations.responses.update'),
            null,
            new OrganizationResource($org),
            200
        );
    }

    public function updateStatus(\Illuminate\Http\Request $request, Organization $organization, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        $toggle->toggle($organization, $value);
        $current = (bool) $organization->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new OrganizationResource($organization->fresh()),
            200
        );
    }

    public function biolabBranches(\Illuminate\Http\Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $branches = Branch::query()
            ->where('organization_id', 1)
            ->where('is_active', true)
            ->with(['city', 'state', 'country'])
            ->orderBy('name_ar')
            ->orderBy('name_en')
            ->get();

        return $this->apiResponse(
            'success Data return',
            __('branches.responses.index'),
            null,
            $branches->map(fn ($branch) => [
                'id' => $branch->id,
                'name_ar' => $branch->name_ar,
                'name_en' => $branch->name_en,
                'name' => $branch->name,
                'city' => $branch->city?->name,
                'state' => $branch->state?->name,
                'country' => $branch->country?->name,
            ]),
            200
        );
    }

    public function destroy(\Illuminate\Http\Request $request, Organization $organization): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('organization-delete')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        try {
            $this->deletionService->delete($organization);

            return $this->apiResponse(
                'success',
                __('organizations.responses.delete'),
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
