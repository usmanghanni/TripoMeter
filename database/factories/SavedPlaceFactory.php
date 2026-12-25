<?php

namespace Database\Factories;

use App\Models\SavedPlace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedPlace>
 */
class SavedPlaceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => 'other',
            'name' => fake()->streetName(),
            'latitude' => fake()->latitude(33.5, 33.8),
            'longitude' => fake()->longitude(72.8, 73.2),
        ];
    }

    public function home(): static
    {
        return $this->state(['kind' => 'home']);
    }

    public function work(): static
    {
        return $this->state(['kind' => 'work']);
    }
}
