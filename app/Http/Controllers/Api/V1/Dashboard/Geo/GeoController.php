<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Geo;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Nnjeim\World\Models\City;


class GeoController extends Controller
{

    public function cities(): JsonResponse
    {
      $country =   City::query()->get();

        return $this->apiResponse(
            'success Data return',
            'success Data return',
            null,
            $country,
            200
        );
    }
}
