<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Products;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Product\StoreProductRequest;
use App\Http\Requests\V1\Product\UpdateProductRequest;
use App\Http\Resources\V1\Products\ProductResource;
use App\Models\Product;
use App\Services\V1\Media\UpdateImageService;
use App\Services\V1\Media\UploadImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function __construct(
        private readonly UploadImageService $uploader,
        private readonly UpdateImageService $updater,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('product-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $query = Product::query()
            ->with(['media', 'manufacturer']);

        // Sorting
        $sortBy = $request->query('sort_by', 'id');
        $sortDirection = $request->query('sort_direction', 'desc');

        // Validate sort direction
        if (! in_array(strtolower($sortDirection), ['asc', 'desc'])) {
            $sortDirection = 'desc';
        }

        // Validate sort by field (security)
        $allowedSortFields = ['id', 'name_en', 'name_ar', 'model', 'created_at', 'updated_at'];
        if (! in_array($sortBy, $allowedSortFields)) {
            $sortBy = 'id';
        }

        $query->orderBy($sortBy, $sortDirection);

        $query->when($request->has('search'), function ($q) use ($request) {
            $q->where('name_en', 'like', "%{$request->search}%")
                ->orWhere('name_ar', 'like', "%{$request->search}%")
                ->orWhere('model', 'like', "%{$request->search}%");
        });

        $perPageParam = $request->query('per_page', 10);
        // Support returning all without pagination via per_page=all
        if ($perPageParam === 'all') {
            $products = $query->get();
        } else {
            $perPage = (int) $perPageParam;
            if ($perPage <= 0) {
                $perPage = 10;
            }
            // Optional safety cap
            if ($perPage > 1000) {
                $perPage = 1000;
            }
            $products = $query->paginate($perPage);
        }

        return $this->apiResponse(
            'success Data return',
            __('products.responses.index'),
            null,
            ProductResource::collection($products),
            200
        );
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('product-show')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $data = $product->load([
            'media',
            'manufacturer',
            'serials' => function ($query) {
                $query->with(['organization:id,name_ar,name_en'])
                    ->withCount('tickets');
            },
        ]);

        return $this->apiResponse(
            'success Data return',
            __('products.responses.show'),
            null,
            new ProductResource($data),
            200
        );
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('product-create')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $product = DB::transaction(function () use ($request) {

            $data = $request->safe()->except(['image']);

            /** @var Product $product */
            $product = Product::query()->create($data);

            if ($request->hasFile('image')) {
                $this->uploader->handle(
                    model: $product,
                    file: $request->file('image')
                );
            }

            return $product;
        });

        return $this->apiResponse(
            'success Data return',
            __('products.responses.create'),
            null,
            new ProductResource($product->load(['media', 'manufacturer'])),
            201
        );
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('product-update')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $product->update($request->safe()->except('image'));

        if ($request->hasFile('image')) {
            $this->updater->handle(
                model: $product,
                file: $request->file('image'),
                collection: config('media.defaults.collection', 'images'),
                replaceMediaId: $request->integer('media_id') ?: null
            );
        }

        return $this->apiResponse(
            'success Data return',
            __('products.responses.update'),
            null,
            new ProductResource($product->load(['media', 'manufacturer'])),
            200
        );
    }

    public function updateStatus(Request $request, Product $product, ToggleActive $toggle): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('product-activate')) {
            return $this->apiResponse(
                'error',
                'غير مصرح لك بالدخول على هذه الصفحة',
                ['غير مصرح لك بالدخول على هذه الصفحة'],
                null,
                403
            );
        }

        $value = $request->has('value') ? (bool) $request->boolean('value') : null;

        $toggle->toggle($product, $value);
        $current = (bool) $product->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.active') : __('app.responses.inactive'),
            null,
            new ProductResource($product->fresh()),
            200
        );
    }
}
