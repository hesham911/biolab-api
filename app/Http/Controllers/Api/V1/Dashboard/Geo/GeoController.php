<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Geo;

use App\Http\Controllers\Controller;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nnjeim\World\Models\Country;
use Nnjeim\World\Models\State;

class GeoController extends Controller
{
    public function cities(): JsonResponse
    {
        $country = City::query()->get();

        return $this->apiResponse(
            'success Data return',
            'success Data return',
            null,
            $country,
            200
        );
    }

    public function countries(): JsonResponse
    {
        $countries = Country::query()
            ->orderBy('name')
            ->get(['id', 'name', 'iso2']);

        return $this->apiResponse(
            'success Data return',
            'success Data return',
            null,
            $countries,
            200
        );
    }

    public function states(Request $request): JsonResponse
    {
        $states = State::query()
            ->when($request->filled('country_id'), fn ($query) => $query->where('country_id', $request->integer('country_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'country_id', 'country_code']);

        return $this->apiResponse(
            'success Data return',
            'success Data return',
            null,
            $states,
            200
        );
    }
}
