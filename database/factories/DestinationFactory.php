<?php

namespace Database\Factories;

use App\Models\Destination;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Destination>
 */
class DestinationFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\Illuminate\Database\Eloquent\Model>
     */
    protected $model = Destination::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'province_id' => \App\Models\Province::factory(),
            'category_id' => 1,
            'name_en' => fake()->company(),
            'name_km' => fake()->sentence(2),
            'description_en' => fake()->paragraph(),
            'description_km' => fake()->sentence(),
            'address' => fake()->address(),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'entrance_fee' => fake()->randomFloat(2, 0, 50),
            'opening_time' => '08:00:00',
            'closing_time' => '18:00:00',
            'image_url' => null,
            'status' => 'active',
        ];
    }
}
