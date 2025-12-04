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
use App\Notifications\V1\Auth\TempPasswordNotification;
use App\Services\V1\Contracts\PhoneServiceInterface;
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
    ) {}

    public function index(\Illuminate\Http\Request $request): JsonResponse
    {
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

    public function show(Organization $organization): JsonResponse
    {
        $data = $organization->load([
            'media',
            'branches.city',
            'branches.state',
            'branches.country',
            'type',
            'customers' => fn ($q) => $q->where('type', 'owner')->with(['phones', 'employee']),

        ]);

        return $this->apiResponse(
            'success Data return',
            __('organizations.responses.show'),
            null,
            new OrganizationResource($data),
            200
        );
    }

    public function store(StoreOrganizationRequest $request, PhoneServiceInterface $phones): JsonResponse
    {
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
                'name_en' => 'Main Branch',
                'name_ar' => 'الفرع الرئيسي',
                'address_en' => 'Main Branch',
                'address_ar' => 'الفرع الرئيسي',
                'latitude' => null,
                'longitude' => null,
                'city_id' => $data['city_id'],
                'state_id' => $territory['state_id'] ?? null,
                'country_id' => $territory['country_id'] ?? null,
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
                $employee = $owner->employee()->create([
                    'name' => $data['manager']['name'],
                    'username' => $data['manager']['email'],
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
                        $employee = $owner->employee()->create([
                            'name' => $mgr['name'] ?? 'Owner',
                            'username' => $mgr['email'] ?? null,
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
                        if (! empty($mgr['email'])) {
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

                            Log::info('Adding phones to owner', [
                                'owner_id' => $owner->id,
                                'cleaned_phones' => $cleanedPhones,
                            ]);

                            $phones->addMany($owner, $cleanedPhones);

                            $hasPrimary = $owner->phones()->where('is_primary', true)->exists();
                            if (! $hasPrimary) {
                                $first = $owner->phones()->orderBy('id')->first();
                                if ($first) {
                                    $phones->setPrimary($first);
                                }
                            }

                            // التحقق من النتيجة
                            $savedPhones = $owner->phones()->get();
                            Log::info('Phones saved successfully', [
                                'owner_id' => $owner->id,
                                'phones_count' => $savedPhones->count(),
                                'phones' => $savedPhones->map(function ($p) {
                                    return [
                                        'id' => $p->id,
                                        'number' => $p->number,
                                        'country_code' => $p->country_code,
                                        'e164' => $p->e164,
                                    ];
                                })->toArray(),
                            ]);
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

    public function updateStatus(Organization $organization, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value') ? (bool) request()->boolean('value') : null;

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

    public function biolabBranches(): JsonResponse
    {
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
}
