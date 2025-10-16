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
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use App\Services\V1\Phone\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Support\Geo\TerritoryResolver;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
    ) {}
    public function index(): JsonResponse
    {
        $organizations = Organization::query()
            ->with('media')
            ->Clients()
            ->latest('id')
            ->paginate(10);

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
            'branches',
            'type',
            'customers' => fn($q) => $q->where('type','owner')->with(['phones','employee']),

        ]);

        return $this->apiResponse(
            'success Data return',
            __('organizations.responses.show'),
            null,
            new OrganizationResource($data),
            200
        );
    }

    public function store(StoreOrganizationRequest $request, PhoneService $phones): JsonResponse
    {
        $data = $request->validated();

        $org = DB::transaction(function () use ($data, $phones,$request) {
            // 1) إنشاء المنظمة
            $org = Organization::query()->create([
                'name_en'   => $data['name_en'],
                'name_ar'   => $data['name_ar'],
                'type_id'   => $data['type_id'],
                'role'      =>  'client',
                'is_active' => $data['is_active'] ?? true,
            ]);

            if ($request->hasFile('image')) {
                $this->uploader->handle(
                    model: $org,
                    file: $request->file('image')
                );
            }

            // 2) إنشاء الفروع (هنستعمل الهيلبر لاحقًا)
            foreach ($data['branches'] as $b) {
                $territory = TerritoryResolver::byCityIdOrFail($b['city_id']);

                Branch::query()->create([
                    'organization_id' => $org->id,
                    'name_en'         => $b['name_en'],
                    'name_ar'         => $b['name_ar'],
                    'address_en'      => $b['address_en'] ?? null,
                    'address_ar'      => $b['address_ar'] ?? null,
                    'latitude'        => $b['latitude'] ?? null,
                    'longitude'       => $b['longitude'] ?? null,
                    'city_id'         => $b['city_id'],
                    'state_id'        => $territory['state_id'] ?? null,
                    'country_id'      => $territory['country_id'] ?? null,
                    'is_active'       => $b['is_active'] ?? true,
                ]);
            }

            // 3) إنشاء الـ owner (مدير الجهة) + هواتفه (اختياري)
            if (!empty($data['manager']) &&
                (filled($data['manager']['name'] ?? null) || filled($data['manager']['email'] ?? null))
            ) {
                /** @var Customer $owner */
                $owner = Customer::query()->create([
                    'organization_id' => $org->id,
                    'type'            => 'owner',
                    'is_active'       => true,
                ]);

                $employee = $owner->employee()->create([
                    'name' => $data['manager']['name'],
                    'username' => $data['manager']['email'],
                    'email' => $data['manager']['email'],
                    'password' => bcrypt(Str::random(8)),
                    'type' => 'customer',
                    'is_active' => true,
                ]);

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

    public function update(UpdateOrganizationRequest $request, Organization $organization, PhoneService $phones): JsonResponse
    {
        $data = $request->validated();

        $org = DB::transaction(function () use ($data, $organization, $phones,$request) {
            $organization->update(collect($data)->only([
                'name_en', 'name_ar', 'type_id', 'is_active', 'website',
            ])->filter(fn($v) => !is_null($v))->all());

            if (array_key_exists('manager', $data) && is_array($data['manager'])) {
                $mgr = $data['manager'];

                /** @var Customer $owner */
                $owner = Customer::query()->firstOrCreate(
                    ['organization_id' => $organization->id, 'type' => 'owner'],
                    [
                        'name'      => $mgr['name']  ?? 'Owner',
                        'email'     => $mgr['email'] ?? null,
                        'password'  => bcrypt(Str::random(16)),
                        'is_active' => true,
                    ]
                );

                // تحدّيث الاسم/الإيميل لو مبعوتين
                $owner->fill(collect($mgr)->only(['name','email'])
                    ->filter(fn($v)=>!is_null($v))->all())->save();

                // استبدال كامل للهواتف (بدون استخدام id/delete)
                if (array_key_exists('phones', $mgr)) {
                    // امسح الحالي (SoftDelete)
                    $owner->phones()->delete();

                    // أضف الجديدة (لو اتبعت قائمة فارغة: يبقى خلاص اتشالوا كلهم)
                    $newPhones = is_array($mgr['phones']) ? $mgr['phones'] : [];
                    if (!empty($newPhones)) {
                        $phones->addMany($owner, $newPhones);

                        // ضمن وجود رقم أساسي واحد على الأقل
                        $hasPrimary = $owner->phones()->where('is_primary', true)->exists();
                        if (!$hasPrimary) {
                            $first = $owner->phones()->orderBy('id')->first();
                            if ($first) {
                                $phones->setPrimary($first);
                            }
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

            return $organization->load(['branches','media','type']);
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
}
