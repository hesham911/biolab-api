<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Engineer>
 */
class EngineerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'is_active' => true,
            'current_branch_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (\App\Models\Engineer $engineer) {
            $engineer->employee()->create([
                'name' => fake()->name(),
                'username' => fake()->unique()->userName(),
                'email' => fake()->unique()->safeEmail(),
                'password' => bcrypt('password'),
                'type' => 'engineer',
                'is_active' => true,
            ]);
        });
    }
}
