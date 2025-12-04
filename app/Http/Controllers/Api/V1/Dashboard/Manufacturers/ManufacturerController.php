<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Manufacturers;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Manufacturer\StoreManufacturerRequest;
use App\Http\Requests\V1\Manufacturer\UpdateManufacturerRequest;
use App\Http\Resources\V1\Manufacturers\ManufacturerResource;
use App\Models\Manufacturer;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManufacturerController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('manufacturer-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $query = Manufacturer::query()
            ->with('media')
            ->orderByDesc('id');

        // Sorting
        $sortBy = $request->query('sort_by', 'id');
        $sortDirection = $request->query('sort_direction', 'desc');

        // Validate sort direction
        if (! in_array(strtolower($sortDirection), ['asc', 'desc'])) {
            $sortDirection = 'desc';
        }

        // Validate sort by field (security)
        $allowedSortFields = ['id', 'name_en', 'name_ar', 'created_at', 'updated_at'];
        if (! in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'id';
        }

        $query->orderBy($sortBy, $sortDirection);

        $query->when($request->has('search'), function ($q) use ($request) {
            $q->where('name_en', 'like', "%{$request->search}%")
                ->orWhere('name_ar', 'like', "%{$request->search}%");
        });

        $perPageParam = $request->query('per_page', 10);
        // Support returning all without pagination via per_page=all
        if ($perPageParam === 'all') {
            $manufacturers = $query->get();
        } else {
            $perPage = (int) $perPageParam;
            if ($perPage <= 0) {
                $perPage = 10;
            }
            // Optional safety cap
            if ($perPage > 1000) {
                $perPage = 1000;
            }
            $manufacturers = $query->paginate($perPage);
        }

        return $this->apiResponse(
            'success Data return',
            __('manufacturers.responses.index'),
            null,
            ManufacturerResource::collection($manufacturers),
            200
        );
    }

    public function show(Request $request, Manufacturer $manufacturer): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('manufacturer-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $manufacturer->load(['media']);

        return $this->apiResponse(
            'success Data return',
            __('manufacturers.responses.show'),
            null,
            new ManufacturerResource($data),
            200
        );
    }

    public function store(StoreManufacturerRequest $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('manufacturer-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $manufacturer = DB::transaction(function () use ($request) {
            $data = $request->safe()->except(['image']);

            /** @var Manufacturer $manufacturer */
            $manufacturer = Manufacturer::query()->create($data);

            if ($request->hasFile('image')) {
                $this->uploader->handle(
                    model: $manufacturer,
                    file: $request->file('image')
                );
            }

            return $manufacturer;
        });

        return $this->apiResponse(
            'success Data return',
            __('manufacturers.responses.create'),
            null,
            new ManufacturerResource($manufacturer->load(['media'])),
            201
        );
    }

    public function update(UpdateManufacturerRequest $request, Manufacturer $manufacturer): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('manufacturer-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $manufacturer->update($request->safe()->except('image'));

        if ($request->hasFile('image')) {
            $this->updater->handle(
                model: $manufacturer,
                file: $request->file('image'),
                collection: config('media.defaults.collection', 'images'),
                replaceMediaId: $request->integer('media_id') ?: null
            );
        }

        return $this->apiResponse(
            'success Data return',
            __('manufacturers.responses.update'),
            null,
            new ManufacturerResource($manufacturer->load(['media'])),
            200
        );
    }

    public function updateStatus(Request $request, Manufacturer $manufacturer, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('manufacturer-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        $toggle->toggle($manufacturer, $value);
        $current = (bool) $manufacturer->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new ManufacturerResource($manufacturer->fresh()),
            200
        );
    }
}
