<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Province;
use App\Models\Trip;
use App\Models\User;
use App\Services\AI\AIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripPlannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->province = Province::factory()->create(['name_en' => 'Siem Reap']);
        $this->destination = Destination::factory()->create([
            'province_id' => $this->province->id,
            'name_en' => 'Angkor Wat',
            'status' => 'active',
        ]);
        $this->destination2 = Destination::factory()->create([
            'province_id' => $this->province->id,
            'name_en' => 'Bayon Temple',
            'status' => 'active',
        ]);
    }

    /**
     * Helper to authenticate a user.
     */
    protected function authenticate(User $user = null): User
    {
        $user ??= User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    /**
     * Helper to mock AIService with a valid itinerary response.
     */
    protected function mockAIService(array $itinerary): void
    {
        $this->mock(AIService::class, function ($mock) use ($itinerary) {
            $mock->shouldReceive('generateText')->andReturn(json_encode($itinerary));
        });
    }

    /**
     * Helper to build a valid trip planner request payload.
     */
    protected function validPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Cambodia Adventure',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'number_of_travelers' => 2,
            'budget' => 300.00,
            'transport_type' => 'car',
            'preferences' => 'Culture, temples, nature and local food',
            'province_ids' => [$this->province->id],
            'destination_ids' => [],
            'language' => 'en',
        ], $overrides);
    }

    /** @test */
    public function guest_cannot_generate_a_trip(): void
    {
        $response = $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $response->assertStatus(401);
    }

    /** @test */
    public function authenticated_user_can_generate_a_valid_trip(): void
    {
        $this->authenticate();

        $this->mockAIService([
            'title' => 'Cambodia Adventure',
            'description' => 'A short trip overview',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Explore temples',
                    'destinations' => [
                        [
                            'destination_id' => $this->destination->id,
                            'arrival_time' => '08:00',
                            'departure_time' => '10:00',
                            'estimated_cost' => 10.00,
                            'notes' => 'Visit Angkor Wat',
                        ],
                    ],
                ],
                [
                    'title' => 'Day 2',
                    'description' => 'More temples',
                    'destinations' => [
                        [
                            'destination_id' => $this->destination2->id,
                            'arrival_time' => '09:00',
                            'departure_time' => '11:00',
                            'estimated_cost' => 5.00,
                            'notes' => 'Visit Bayon Temple',
                        ],
                    ],
                ],
                [
                    'title' => 'Day 3',
                    'description' => 'Final day',
                    'destinations' => [],
                ],
            ],
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'user_id',
                'title',
                'description',
                'start_date',
                'end_date',
                'duration',
                'number_of_travelers',
                'budget',
                'transport_type',
                'preferences',
                'status',
                'trip_days',
            ],
            'message',
        ]);

        $this->assertDatabaseHas('trips', [
            'title' => 'Cambodia Adventure',
            'duration' => 3,
        ]);
        $this->assertDatabaseHas('trip_days', [
            'day_number' => 1,
        ]);
        $this->assertDatabaseHas('trip_days', [
            'day_number' => 2,
        ]);
        $this->assertDatabaseHas('trip_days', [
            'day_number' => 3,
        ]);
        $this->assertDatabaseHas('trip_destinations', [
            'destination_id' => $this->destination->id,
        ]);
    }

    /** @test */
    public function ai_service_is_mocked_not_real_gemini(): void
    {
        $this->authenticate();

        $this->mockAIService([
            'title' => 'Test',
            'description' => 'Test',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Test',
                    'destinations' => [],
                ],
                [
                    'title' => 'Day 2',
                    'description' => 'Test',
                    'destinations' => [],
                ],
                [
                    'title' => 'Day 3',
                    'description' => 'Test',
                    'destinations' => [],
                ],
            ],
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $response->assertStatus(201);
    }

    /** @test */
    public function generated_trip_days_are_saved_correctly(): void
    {
        $this->authenticate();

        $this->mockAIService([
            'title' => 'Trip',
            'description' => 'Desc',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Desc 1',
                    'destinations' => [],
                ],
                [
                    'title' => 'Day 2',
                    'description' => 'Desc 2',
                    'destinations' => [],
                ],
                [
                    'title' => 'Day 3',
                    'description' => 'Desc 3',
                    'destinations' => [],
                ],
            ],
        ]);

        $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $trip = Trip::first();
        $this->assertNotNull($trip);
        $this->assertCount(3, $trip->tripDays);
        $this->assertEquals(1, $trip->tripDays->first()->day_number);
        $this->assertEquals(3, $trip->tripDays->last()->day_number);
    }

    /** @test */
    public function generated_trip_destinations_are_saved_correctly(): void
    {
        $this->authenticate();

        $this->mockAIService([
            'title' => 'Trip',
            'description' => 'Desc',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Desc 1',
                    'destinations' => [
                        [
                            'destination_id' => $this->destination->id,
                            'arrival_time' => '08:00',
                            'departure_time' => '10:00',
                            'estimated_cost' => 10.00,
                            'notes' => 'Note 1',
                        ],
                        [
                            'destination_id' => $this->destination2->id,
                            'arrival_time' => '11:00',
                            'departure_time' => '13:00',
                            'estimated_cost' => 5.00,
                            'notes' => 'Note 2',
                        ],
                    ],
                ],
                [
                    'title' => 'Day 2',
                    'description' => 'Desc 2',
                    'destinations' => [],
                ],
                [
                    'title' => 'Day 3',
                    'description' => 'Desc 3',
                    'destinations' => [],
                ],
            ],
        ]);

        $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $trip = Trip::first();
        $destinations = $trip->tripDays->first()->tripDestinations;

        $this->assertCount(2, $destinations);
        $this->assertEquals(1, $destinations->first()->visit_order);
        $this->assertEquals(2, $destinations->last()->visit_order);
        $this->assertEquals('08:00', $destinations->first()->arrival_time);
        $this->assertEquals(10.00, $destinations->first()->estimated_cost);
    }

    /** @test */
    public function invalid_dates_return_422(): void
    {
        $this->authenticate();

        $payload = $this->validPayload([
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-10',
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
    }

    /** @test */
    public function past_start_date_returns_422(): void
    {
        $this->authenticate();

        $payload = $this->validPayload([
            'start_date' => '2020-01-01',
            'end_date' => '2020-01-02',
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
    }

    /** @test */
    public function invalid_province_ids_return_422(): void
    {
        $this->authenticate();

        $payload = $this->validPayload([
            'province_ids' => [99999],
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
    }

    /** @test */
    public function invalid_destination_ids_return_422(): void
    {
        $this->authenticate();

        $payload = $this->validPayload([
            'destination_ids' => [99999],
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
    }

    /** @test */
    public function empty_destination_results_are_handled(): void
    {
        $this->authenticate();

        // Select a province that has no active destinations
        $emptyProvince = Province::factory()->create(['name_en' => 'Empty Province']);

        $this->mockAIService([
            'title' => 'Trip',
            'description' => 'Desc',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Desc 1',
                    'destinations' => [],
                ],
            ],
        ]);

        $payload = $this->validPayload([
            'province_ids' => [$emptyProvince->id],
            'destination_ids' => [],
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
        $response->assertJsonFragment(['code' => 'TRIP_PLANNER_ERROR']);
    }

    /** @test */
    public function invalid_ai_json_does_not_create_a_trip(): void
    {
        $this->authenticate();

        $this->mock(AIService::class, function ($mock) {
            $mock->shouldReceive('generateText')->andReturn('not valid json {{{');
        });

        $response = $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $response->assertStatus(422);
        $this->assertDatabaseCount('trips', 0);
    }

    /** @test */
    public function ai_returns_unknown_destination_id_request_is_rejected(): void
    {
        $this->authenticate();

        $this->mockAIService([
            'title' => 'Trip',
            'description' => 'Desc',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Desc 1',
                    'destinations' => [
                        [
                            'destination_id' => 99999,
                            'arrival_time' => '08:00',
                            'departure_time' => '10:00',
                            'estimated_cost' => 10.00,
                            'notes' => 'Unknown destination',
                        ],
                    ],
                ],
            ],
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $response->assertStatus(422);
        $this->assertDatabaseCount('trips', 0);
    }

    /** @test */
    public function ai_provider_failure_does_not_create_a_partial_trip(): void
    {
        $this->authenticate();

        $this->mock(AIService::class, function ($mock) {
            $mock->shouldReceive('generateText')->andThrow(new \RuntimeException('Gemini API error'));
        });

        $response = $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $response->assertStatus(502);
        $this->assertDatabaseCount('trips', 0);
    }

    /** @test */
    public function user_can_list_only_their_own_trips(): void
    {
        $user = $this->authenticate();
        $otherUser = User::factory()->create();

        Trip::factory()->count(3)->create(['user_id' => $user->id]);
        Trip::factory()->count(2)->create(['user_id' => $otherUser->id]);

        $response = $this->getJson('/api/trips');

        $response->assertStatus(200);
        $this->assertCount(3, $response->json('data'));
        foreach ($response->json('data') as $trip) {
            $this->assertEquals($user->id, $trip['user_id']);
        }
    }

    /** @test */
    public function user_can_view_their_own_trip(): void
    {
        $user = $this->authenticate();

        $trip = Trip::factory()->create(['user_id' => $user->id]);

        $response = $this->getJson('/api/trips/' . $trip->id);

        $response->assertStatus(200);
        $this->assertEquals($trip->id, $response->json('data.id'));
    }

    /** @test */
    public function user_cannot_view_another_users_trip(): void
    {
        $this->authenticate();

        $otherUser = User::factory()->create();
        $trip = Trip::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->getJson('/api/trips/' . $trip->id);

        $response->assertStatus(404);
    }

    /** @test */
    public function trip_days_and_destinations_are_returned_in_correct_order(): void
    {
        $this->authenticate();

        $this->mockAIService([
            'title' => 'Trip',
            'description' => 'Desc',
            'days' => [
                [
                    'title' => 'Day 1',
                    'description' => 'Desc 1',
                    'destinations' => [
                        [
                            'destination_id' => $this->destination->id,
                            'arrival_time' => '08:00',
                            'departure_time' => '10:00',
                            'estimated_cost' => 10.00,
                            'notes' => 'First',
                        ],
                        [
                            'destination_id' => $this->destination2->id,
                            'arrival_time' => '11:00',
                            'departure_time' => '13:00',
                            'estimated_cost' => 5.00,
                            'notes' => 'Second',
                        ],
                    ],
                ],
                [
                    'title' => 'Day 2',
                    'description' => 'Desc 2',
                    'destinations' => [],
                ],
                [
                    'title' => 'Day 3',
                    'description' => 'Desc 3',
                    'destinations' => [],
                ],
            ],
        ]);

        $this->postJson('/api/ai/trip-planner', $this->validPayload());

        $trip = Trip::first();

        $response = $this->getJson('/api/trips/' . $trip->id);

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertEquals(1, $data['trip_days'][0]['day_number']);
        $this->assertEquals(3, $data['trip_days'][2]['day_number']);
        $this->assertEquals(1, $data['trip_days'][0]['trip_destinations'][0]['visit_order']);
        $this->assertEquals(2, $data['trip_days'][0]['trip_destinations'][1]['visit_order']);
    }

    /** @test */
    public function duration_limited_to_30_days(): void
    {
        $this->authenticate();

        $payload = $this->validPayload([
            'start_date' => '2026-12-01',
            'end_date' => '2027-01-10',
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
    }

    /** @test */
    public function duplicate_province_ids_return_422(): void
    {
        $this->authenticate();

        $payload = $this->validPayload([
            'province_ids' => [$this->province->id, $this->province->id],
        ]);

        $response = $this->postJson('/api/ai/trip-planner', $payload);

        $response->assertStatus(422);
    }
}
