<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Sliders;

use App\Actions\ToggleActive;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Sliders\StoreSliderRequest;
use App\Http\Requests\V1\Sliders\UpdateSliderRequest;
use App\Http\Resources\V1\Sliders\SliderResource;
use App\Models\Slider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SliderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Slider::class);

        $query = Slider::query()
            ->with(['media'])
            ->orderByDesc('id')
            ->ordered();

        // Filter by active status
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Search by link
        if ($request->filled('search')) {
            $query->where('link', 'like', '%' . $request->search . '%');
        }

        $sliders = $query->paginate($request->get('per_page', 15));

        return $this->apiResponse(
            'success Data return',
            __('sliders.responses.index'),
            null,
            SliderResource::collection($sliders),
            200
        );
    }

    public function show(Slider $slider): JsonResponse
    {
        $this->authorize('view', $slider);

        $slider->load(['media']);

        return $this->apiResponse(
            'success Data return',
            __('sliders.responses.show'),
            null,
            new SliderResource($slider),
            200
        );
    }

    public function store(StoreSliderRequest $request): JsonResponse
    {
        $this->authorize('create', Slider::class);

        $slider = DB::transaction(function () use ($request) {
            $data = $request->validated();
            
            // Remove image from data as we'll handle it separately
            unset($data['image']);
            
            $slider = Slider::create($data);

            // Attach image if provided
            if ($request->hasFile('image')) {
                $slider->addMediaFromRequest('image')
                    ->toMediaCollection('images');
            }

            return $slider->load(['media']);
        });

        return $this->apiResponse(
            'success Data return',
            __('sliders.responses.create'),
            null,
            new SliderResource($slider),
            201
        );
    }

    public function update(UpdateSliderRequest $request, Slider $slider): JsonResponse
    {
        $this->authorize('update', $slider);

        $slider = DB::transaction(function () use ($request, $slider) {
            $data = $request->validated();
            
            // Remove image from data as we'll handle it separately
            unset($data['image']);
            
            $slider->update($data);

            // Update image if provided
            if ($request->hasFile('image')) {
                // Clear existing images
                $slider->clearMediaCollection('images');
                
                // Add new image
                $slider->addMediaFromRequest('image')
                    ->toMediaCollection('images');
            }

            return $slider->load(['media']);
        });

        return $this->apiResponse(
            'success Data return',
            __('sliders.responses.update'),
            null,
            new SliderResource($slider),
            200
        );
    }

    public function updateStatus(Slider $slider, ToggleActive $toggle): JsonResponse
    {
        $this->authorize('update', $slider);

        $value = request()->has('value') ? (bool) request()->boolean('value') : null;
        $toggle->toggle($slider, $value);
        
        $current = (bool) $slider->is_active;

        return $this->apiResponse(
            'success Data return',
            $current ? __('app.responses.activated') : __('app.responses.deactivated'),
            null,
            new SliderResource($slider->fresh()),
            200
        );
    }

    public function destroy(Slider $slider): JsonResponse
    {
        $this->authorize('delete', $slider);

        $slider->delete();

        return $this->apiResponse(
            'success Data return',
            __('sliders.responses.delete'),
            null,
            null,
            204
        );
    }
}
