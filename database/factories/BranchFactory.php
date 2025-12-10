<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Branch>
 */
class BranchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name_en' => fake()->company().' Branch',
            'name_ar' => fake()->company().' فرع',
            'address_en' => fake()->address(),
            'address_ar' => fake()->address(),
            'is_active' => true,
        ];
    }
}
