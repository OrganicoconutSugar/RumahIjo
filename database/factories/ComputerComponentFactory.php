<?php

namespace Database\Factories;

use App\Models\ComputerComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ComputerComponent>
 */
class ComputerComponentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'type' => fake()->randomElement(ComputerComponent::TYPES),
            'price' => fake()->numberBetween(350_000, 15_000_000),
        ];
    }
}
