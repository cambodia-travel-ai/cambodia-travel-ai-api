<?php

namespace Database\Factories;

use App\Models\Trip;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Trip>
 */
class TripFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\Illuminate\Database\Eloquent\Model>
     */
    protected $model = Trip::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = Carbon::parse(fake()->dateTimeBetween('+1 day', '+30 days'))->format('Y-m-d');
        $endDate = Carbon::parse($startDate)->addDays(fake()->numberBetween(0, 5))->format('Y-m-d');

        return [
            'user_id' => \App\Models\User::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'duration' => (int) Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1,
            'number_of_travelers' => fake()->numberBetween(1, 5),
            'budget' => fake()->randomFloat(2, 100, 5000),
            'transport_type' => fake()->randomElement(['car', 'bus', 'tuk_tuk', 'motorbike']),
            'preferences' => fake()->sentence(),
            'status' => 'planned',
        ];
    }
}
