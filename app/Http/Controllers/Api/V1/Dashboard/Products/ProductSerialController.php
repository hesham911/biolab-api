<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Products;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Product\StoreProductSerialRequest;
use App\Http\Requests\V1\Product\UpdateProductSerialRequest;
use App\Http\Resources\V1\Products\ProductSerialResource;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductSerial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductSerialController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $productSerial = ProductSerial::query()
            ->when($request->has('status'),function ($q) use ($request){
                $q->where('status',$request->status);
            })
            ->with(['product'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('product_serials.responses.index'),
            null,
            ProductSerialResource::collection($productSerial),
            200
        );
    }

    public function indexBarOrganization(Request $request): JsonResponse
    {
        $productSerial = ProductSerial::query()
            ->where('organization_id', $request->organization_id)
            ->with(['product', 'branch'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('product_serials.responses.index'),
            null,
            ProductSerialResource::collection($productSerial),
            200
        );
    }

    public function indexBarBranch(Request $request): JsonResponse
    {

        $productSerial = ProductSerial::query()
            ->where('branch_id', $request->branch_id)
            ->with(['product'])
            ->orderByDesc('id')
            ->paginate(10);

        return $this->apiResponse(
            'success Data return',
            __('product_serials.responses.index'),
            null,
            ProductSerialResource::collection($productSerial),
            200
        );
    }

    public function indexBerProduct(Product $product): JsonResponse
    {
       $data =  $product->serials;

       return $this->apiResponse(
           'success Data return',
           __('product_serials.responses.show'),
           null,
           ProductSerialResource::collection($data),
           200
       );
    }

    public function show(ProductSerial $productSerial): JsonResponse
    {
        $data = $productSerial->load(['product']);

        return $this->apiResponse(
            'success Data return',
            __('product_serials.responses.show'),
            null,
            new ProductSerialResource($data),
            200
        );
    }
    public function store(StoreProductSerialRequest $request): JsonResponse
    {
        $productSerial = DB::transaction(function () use ($request) {
            $data = $request->validated();
            if ($request->has('organization_id')){
                $data['organization_id'] = $request->organization_id;
            }
            if ($request->has('branch_id')){
                $data['branch_id'] = $request->branch_id;
            }
            if ($request->has('operating_date')){
                $data['operating_date'] = $request->operating_date;
            }
            if ($request->has('status')){
                $data['status'] = $request->status;
            }

            /** @var ProductSerial $productSerial */
            $productSerial = ProductSerial::query()->create($data);

            return $productSerial;
        });

        return $this->apiResponse(
            'success Data return',
            __('product_serials.responses.create'),
            null,
            new ProductSerialResource($productSerial),
            201
        );
    }

    public function update(UpdateProductSerialRequest $request,ProductSerial $productSerial): JsonResponse
    {
        $productSerial->update($request->validated());

        return $this->apiResponse(
            'success Data return',
            __('product_serials.responses.update'),
            null,
            new ProductSerialResource($productSerial),
            201
        );
    }

    public function block(ProductSerial $productSerial, ToggleActive $toggle): JsonResponse
    {
        $value = request()->has('value')
            ? request()->boolean('value')
            : (request()->has('is_blocked') ? request()->boolean('is_blocked') : null);


        $toggle->toggle($productSerial, $value, 'is_blocked');

        $productSerial->refresh();
        $current = (bool) $productSerial->is_blocked;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.blocked') : __('app.responses.unblocked'),
            null,
            new ProductSerialResource($productSerial),
            200
        );
    }
}
