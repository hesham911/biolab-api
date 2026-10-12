<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Nnjeim\World\Models\City as WorldCity;

/**
 * Application level city model.
 *
 * Extends the nnjeim/world package model so that package seeded records and
 * cities created from the dashboard live in the same `cities` table and stay
 * interchangeable everywhere the package resolves `world.models.cities`.
 */
class City extends WorldCity
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = is_string($term) ? trim($term) : '';

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term): void {
            $builder->where('name', 'like', "%{$term}%")
                ->orWhereHas('state', fn (Builder $state) => $state->where('name', 'like', "%{$term}%"))
                ->orWhereHas('country', fn (Builder $country) => $country->where('name', 'like', "%{$term}%"));
        });
    }
}
