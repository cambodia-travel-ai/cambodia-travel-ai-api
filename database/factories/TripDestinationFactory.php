<?php

namespace Database\Factories;

use App\Models\TripDestination;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\TripDestination>
 */
class TripDestinationFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\Illuminate\Database\Eloquent\Model>
     */
    protected $model = TripDestination::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trip_day_id' => \App\Models\TripDay::factory(),
            'destination_id' => \App\Models\Destination::factory(),
            'visit_order' => 1,
            'arrival_time' => '08:00',
            'departure_time' => '10:00',
            'estimated_cost' => fake()->randomFloat(2, 0, 100),
            'notes' => fake()->sentence(),
        ];
    }
}
