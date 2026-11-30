<?php

namespace App\Services\AI;

use App\Models\Destination;
use App\Models\Trip;
use App\Models\TripDay;
use App\Models\TripDestination;
use App\Services\AI\AIService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class TripPlannerService
{
    protected AIService $ai;

    public function __construct(AIService $ai)
    {
        $this->ai = $ai;
    }

    /**
     * Generate and save a trip itinerary using the AI provider.
     *
     * @param array $data
     * @param int $userId
     * @return Trip
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function plan(array $data, int $userId): Trip
    {
        $startDate = Carbon::parse($data['start_date']);
        $endDate = Carbon::parse($data['end_date']);
        $duration = (int) $startDate->diffInDays($endDate) + 1;

        $allowedDestinationIds = $this->getAllowedDestinationIds($data);

        if (empty($allowedDestinationIds)) {
            throw new InvalidArgumentException('No active destinations available for the selected criteria.');
        }

        $destinations = Destination::with('province')
            ->whereIn('id', $allowedDestinationIds)
            ->get();

        $prompt = $this->buildPrompt($data, $duration, $destinations);
        $systemInstruction = $this->buildSystemInstruction($data['language'] ?? 'en');

        $aiResponse = $this->ai->generateText($prompt, $systemInstruction);

        $itinerary = $this->parseAiResponse($aiResponse, $duration, $allowedDestinationIds);

        return DB::transaction(function () use ($data, $userId, $duration, $itinerary, $startDate): Trip {
            $trip = Trip::create([
                'user_id' => $userId,
                'title' => $itinerary['title'] ?? $data['title'] ?? 'Untitled Trip',
                'description' => $itinerary['description'] ?? '',
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'duration' => $duration,
                'number_of_travelers' => $data['number_of_travelers'],
                'budget' => $data['budget'] ?? null,
                'transport_type' => $data['transport_type'] ?? null,
                'preferences' => $data['preferences'] ?? null,
                'status' => 'planned',
            ]);

            foreach ($itinerary['days'] as $dayIndex => $dayData) {
                $dayNumber = $dayIndex + 1;
                $tripDate = (clone $startDate)->addDays($dayIndex)->format('Y-m-d');

                $tripDay = TripDay::create([
                    'trip_id' => $trip->id,
                    'day_number' => $dayNumber,
                    'trip_date' => $tripDate,
                    'title' => $dayData['title'] ?? 'Day ' . $dayNumber,
                    'description' => $dayData['description'] ?? '',
                ]);

                foreach ($dayData['destinations'] as $visitOrder => $destData) {
                    TripDestination::create([
                        'trip_day_id' => $tripDay->id,
                        'destination_id' => (int) $destData['destination_id'],
                        'visit_order' => $visitOrder + 1,
                        'arrival_time' => $destData['arrival_time'] ?? null,
                        'departure_time' => $destData['departure_time'] ?? null,
                        'estimated_cost' => $destData['estimated_cost'] ?? 0.00,
                        'notes' => $destData['notes'] ?? null,
                    ]);
                }
            }

            return $trip->load(['tripDays.tripDestinations.destination.province']);
        });
    }

    /**
     * Get the set of destination IDs the AI is allowed to select from.
     *
     * @param array $data
     * @return array<int>
     */
    protected function getAllowedDestinationIds(array $data): array
    {
        $query = Destination::where('status', 'active');

        $provinceIds = $data['province_ids'] ?? null;
        $destinationIds = $data['destination_ids'] ?? null;

        if ($provinceIds) {
            $query->whereIn('province_id', $provinceIds);
        }

        if ($destinationIds) {
            $query->whereIn('id', $destinationIds);
        }

        return $query->pluck('id')->all();
    }

    /**
     * Build the system instruction for the AI.
     */
    protected function buildSystemInstruction(string $language): string
    {
        $langLabel = $language === 'km' ? 'Khmer' : 'English';

        return <<<INSTRUCTION
You are a professional Cambodia travel planner. Your job is to create practical, well-organized travel itineraries for tourists visiting Cambodia.

Rules:
1. Generate a practical travel itinerary for Cambodia based on the trip details provided.
2. Consider trip duration, budget, transportation, number of travelers, and preferences.
3. Respond in the requested language: {$langLabel}.
4. Use ONLY the destination records supplied in the available destinations list. Do not invent destinations.
5. Return valid JSON only, without Markdown fences (no \`\`\`json or \`\`\`) and without any additional explanations before or after the JSON.
6. Never invent destination IDs. Only use IDs from the supplied destination list.
7. Do not claim that prices or opening hours are guaranteed; they are estimates only.
8. Avoid scheduling unrealistic travel sequences (e.g., destinations far apart in the same day).
9. Each day must have a title, description, and a list of destinations.
10. Each destination entry must include destination_id, arrival_time, departure_time, estimated_cost, and notes.
INSTRUCTION;
    }

    /**
     * Build the user prompt with trip details and available destinations.
     *
     * @param array $data
     * @param int $duration
     * @param \Illuminate\Database\Eloquent\Collection $destinations
     * @return string
     */
    protected function buildPrompt(array $data, int $duration, $destinations): string
    {
        $destinationList = $destinations->map(function ($d) {
            return [
                'id' => $d->id,
                'name_en' => $d->name_en,
                'name_km' => $d->name_km,
                'description_en' => $d->description_en,
                'description_km' => $d->description_km,
                'address' => $d->address,
                'latitude' => $d->latitude,
                'longitude' => $d->longitude,
                'entrance_fee' => $d->entrance_fee,
                'opening_time' => $d->opening_time instanceof \Carbon\Carbon
                    ? $d->opening_time->format('H:i')
                    : $d->opening_time,
                'closing_time' => $d->closing_time instanceof \Carbon\Carbon
                    ? $d->closing_time->format('H:i')
                    : $d->closing_time,
                'province' => $d->province ? $d->province->name_en : null,
            ];
        })->values()->all();

        $destinationsJson = json_encode($destinationList, JSON_UNESCAPED_UNICODE);

        $title = $data['title'] ?? 'Cambodia Trip';
        $budget = $data['budget'] ?? 'not specified';
        $transportType = $data['transport_type'] ?? 'not specified';
        $preferences = $data['preferences'] ?? 'none specified';
        $language = $data['language'] ?? 'en';

        return <<<PROMPT
Please generate a Cambodia travel itinerary with the following details:

Trip title: {$title}
Start date: {$data['start_date']}
End date: {$data['end_date']}
Duration: {$duration} day(s)
Number of travelers: {$data['number_of_travelers']}
Budget: {$budget} USD
Transport type: {$transportType}
Preferences: {$preferences}
Language: {$language}

Available destinations (use only these IDs):
{$destinationsJson}

Return a JSON object with this exact structure:
{
  "title": "Trip title",
  "description": "Short trip overview",
  "days": [
    {
      "title": "Day title",
      "description": "Day description",
      "destinations": [
        {
          "destination_id": 1,
          "arrival_time": "08:00",
          "departure_time": "10:00",
          "estimated_cost": 10.00,
          "notes": "Visit notes"
        }
      ]
    }
  ]
}

The number of days in the "days" array must equal exactly {$duration}.
Each destination_id must be one of the IDs from the available destinations list.
Times must be in 24-hour format (HH:MM).
Estimated costs must be non-negative numbers.
PROMPT;
    }

    /**
     * Parse and validate the AI response.
     *
     * @param string $response
     * @param int $expectedDays
     * @param array<int> $allowedDestinationIds
     * @return array
     * @throws InvalidArgumentException
     */
    protected function parseAiResponse(string $response, int $expectedDays, array $allowedDestinationIds): array
    {
        $cleaned = $this->stripMarkdownFences($response);

        $data = json_decode($cleaned, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            throw new InvalidArgumentException('Invalid JSON response from AI provider.');
        }

        if (!isset($data['title']) || !is_string($data['title'])) {
            throw new InvalidArgumentException('AI response missing required field: title.');
        }

        if (!isset($data['description']) || !is_string($data['description'])) {
            throw new InvalidArgumentException('AI response missing required field: description.');
        }

        if (!isset($data['days']) || !is_array($data['days'])) {
            throw new InvalidArgumentException('AI response missing required field: days.');
        }

        if (count($data['days']) !== $expectedDays) {
            throw new InvalidArgumentException(
                sprintf('AI response must contain exactly %d day(s), got %d.', $expectedDays, count($data['days']))
            );
        }

        $validatedDays = [];

        foreach ($data['days'] as $dayIndex => $day) {
            if (!is_array($day)) {
                throw new InvalidArgumentException(sprintf('Day %d is not a valid object.', $dayIndex + 1));
            }

            if (!isset($day['title']) || !is_string($day['title'])) {
                throw new InvalidArgumentException(sprintf('Day %d missing required field: title.', $dayIndex + 1));
            }

            if (!isset($day['description']) || !is_string($day['description'])) {
                throw new InvalidArgumentException(sprintf('Day %d missing required field: description.', $dayIndex + 1));
            }

            if (!isset($day['destinations']) || !is_array($day['destinations'])) {
                throw new InvalidArgumentException(sprintf('Day %d missing required field: destinations.', $dayIndex + 1));
            }

            $validatedDestinations = [];

            foreach ($day['destinations'] as $destIndex => $dest) {
                if (!is_array($dest)) {
                    throw new InvalidArgumentException(sprintf('Day %d destination %d is not a valid object.', $dayIndex + 1, $destIndex + 1));
                }

                if (!isset($dest['destination_id']) || !is_numeric($dest['destination_id'])) {
                    throw new InvalidArgumentException(sprintf('Day %d destination %d missing destination_id.', $dayIndex + 1, $destIndex + 1));
                }

                $destId = (int) $dest['destination_id'];

                if (!in_array($destId, $allowedDestinationIds, true)) {
                    throw new InvalidArgumentException(
                        sprintf('Day %d destination %d uses unauthorized destination ID %d.', $dayIndex + 1, $destIndex + 1, $destId)
                    );
                }

                if (isset($dest['arrival_time']) && $dest['arrival_time'] !== null && ! $this->isValidTime($dest['arrival_time'])) {
                    throw new InvalidArgumentException(sprintf('Day %d destination %d has invalid arrival_time.', $dayIndex + 1, $destIndex + 1));
                }

                if (isset($dest['departure_time']) && $dest['departure_time'] !== null && ! $this->isValidTime($dest['departure_time'])) {
                    throw new InvalidArgumentException(sprintf('Day %d destination %d has invalid departure_time.', $dayIndex + 1, $destIndex + 1));
                }

                if (isset($dest['estimated_cost']) && $dest['estimated_cost'] !== null && (!is_numeric($dest['estimated_cost']) || $dest['estimated_cost'] < 0)) {
                    throw new InvalidArgumentException(sprintf('Day %d destination %d has invalid estimated_cost.', $dayIndex + 1, $destIndex + 1));
                }

                $validatedDestinations[] = [
                    'destination_id' => $destId,
                    'arrival_time' => $dest['arrival_time'] ?? null,
                    'departure_time' => $dest['departure_time'] ?? null,
                    'estimated_cost' => $dest['estimated_cost'] ?? 0.00,
                    'notes' => $dest['notes'] ?? null,
                ];
            }

            $validatedDays[] = [
                'title' => $day['title'],
                'description' => $day['description'],
                'destinations' => $validatedDestinations,
            ];
        }

        return [
            'title' => $data['title'],
            'description' => $data['description'],
            'days' => $validatedDays,
        ];
    }

    /**
     * Strip Markdown code fences from a string.
     */
    protected function stripMarkdownFences(string $text): string
    {
        $text = trim($text);

        if (preg_match('/^```(?:json)?\s*\n(.*?)\n```\s*$/s', $text, $matches)) {
            return trim($matches[1]);
        }

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*\n/', '', $text);
            $text = preg_replace('/\n```\s*$/', '', $text);
        }

        return trim($text);
    }

    /**
     * Validate a 24-hour time string (HH:MM).
     */
    protected function isValidTime(string $time): bool
    {
        return (bool) preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time);
    }
}
