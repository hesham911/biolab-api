<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Geo;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Geo\StoreCityRequest;
use App\Http\Requests\V1\Geo\UpdateCityRequest;
use App\Http\Resources\V1\Geo\CityResource;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Nnjeim\World\Models\Country;
use Nnjeim\World\Models\State;

class CityController extends Controller
{
    private const ALLOWED_SORT_FIELDS = ['id', 'name', 'country_id', 'state_id'];

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('city-show')) {
            return $this->forbidden();
        }

        $sortBy = $request->query('sort_by', 'id');
        if (! in_array($sortBy, self::ALLOWED_SORT_FIELDS, true)) {
            $sortBy = 'id';
        }

        $sortDirection = strtolower((string) $request->query('sort_direction', 'desc'));
        if (! in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'desc';
        }

        $query = City::query()
            ->with(['country', 'state'])
            ->search($request->query('search'))
            ->when($request->filled('country_id'), fn ($q) => $q->where('country_id', $request->integer('country_id')))
            ->when($request->filled('state_id'), fn ($q) => $q->where('state_id', $request->integer('state_id')))
            ->orderBy($sortBy, $sortDirection);

        $perPageParam = $request->query('per_page', 10);

        if ($perPageParam === 'all') {
            $cities = $query->get();
        } else {
            $perPage = (int) $perPageParam;
            if ($perPage <= 0) {
                $perPage = 10;
            }
            if ($perPage > 1000) {
                $perPage = 1000;
            }
            $cities = $query->paginate($perPage);
        }

        return $this->apiResponse(
            'success Data return',
            __('cities.responses.index'),
            null,
            CityResource::collection($cities),
            200
        );
    }

    public function show(Request $request, City $city): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('city-show')) {
            return $this->forbidden();
        }

        return $this->apiResponse(
            'success Data return',
            __('cities.responses.show'),
            null,
            new CityResource($city->load(['country', 'state'])),
            200
        );
    }

    public function store(StoreCityRequest $request): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('city-create')) {
            return $this->forbidden();
        }

        /** @var City $city */
        $city = City::query()->create($this->packageCompatibleAttributes($request->validated()));

        return $this->apiResponse(
            'success Data return',
            __('cities.responses.create'),
            null,
            new CityResource($city->load(['country', 'state'])),
            201
        );
    }

    public function update(UpdateCityRequest $request, City $city): JsonResponse
    {
        if (! $request->user()->hasPermissionTo('city-update')) {
            return $this->forbidden();
        }

        $city->update($this->packageCompatibleAttributes($request->validated()));

        return $this->apiResponse(
            'success Data return',
            __('cities.responses.update'),
            null,
            new CityResource($city->fresh()->load(['country', 'state'])),
            200
        );
    }

    /**
     * The `cities` table carries a non nullable `country_code` mirrored from the
     * country iso2, so it is derived here instead of being accepted from input.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function packageCompatibleAttributes(array $validated): array
    {
        /** @var Country $country */
        $country = Country::query()->findOrFail($validated['country_id']);

        /** @var State $state */
        $state = State::query()->findOrFail($validated['state_id']);

        $validated['country_id'] = $country->getKey();
        $validated['state_id'] = $state->getKey();
        $validated['country_code'] = $country->iso2;

        return $validated;
    }

    private function forbidden(): JsonResponse
    {
        return $this->apiResponse(
            'error',
            'غير مصرح لك بالدخول على هذه الصفحة',
            ['غير مصرح لك بالدخول على هذه الصفحة'],
            null,
            403
        );
    }
}
