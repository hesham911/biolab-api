<?php

namespace App\Http\Controllers\Api\V1\MobileApps\Sliders;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Sliders\SliderResource;
use App\Models\Slider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SlidersController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $sliders = Slider::active()
            ->with(['media'])
            ->ordered()
            ->get();

        return $this->apiResponse(
            'success',
            'Active sliders retrieved successfully',
            null,
            SliderResource::collection($sliders),
            200
        );
    }
}
