<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\TripPlannerRequest;
use App\Http\Resources\TripDestinationResource;
use App\Http\Resources\TripDayResource;
use App\Http\Resources\TripResource;
use App\Models\Trip;
use App\Services\AI\TripPlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class TripController extends Controller
{
    protected TripPlannerService $tripPlanner;

    public function __construct(TripPlannerService $tripPlanner)
    {
        $this->tripPlanner = $tripPlanner;
    }

    /**
     * Generate and save a trip itinerary using AI.
     *
     * POST /api/ai/trip-planner
     */
    public function store(TripPlannerRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $trip = $this->tripPlanner->plan($validated, auth()->id());

            return response()->json([
                'success' => true,
                'data' => new TripResource($trip->load([
                    'tripDays.tripDestinations.destination.province',
                ])),
                'message' => 'Trip itinerary generated successfully.',
            ], 201);
        } catch (InvalidArgumentException $e) {
            Log::warning('Trip planner validation error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'code' => 'TRIP_PLANNER_ERROR',
            ], 422);
        } catch (RuntimeException $e) {
            Log::error('AI provider failure: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'error' => 'Unable to generate trip itinerary at this time. Please try again later.',
                'code' => 'AI_SERVICE_ERROR',
            ], 502);
        } catch (\Throwable $e) {
            Log::error('Unexpected trip planner error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'error' => 'An unexpected error occurred while generating the trip itinerary.',
                'code' => 'INTERNAL_ERROR',
            ], 500);
        }
    }

    /**
     * List the authenticated user's trips.
     *
     * GET /api/trips
     */
    public function index(Request $request): JsonResponse
    {
        $trips = Trip::where('user_id', auth()->id())
            ->with(['tripDays.tripDestinations.destination.province'])
            ->latest('created_at')
            ->paginate($request->get('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => TripResource::collection($trips),
            'meta' => $trips->toArray()['meta'] ?? [],
        ]);
    }

    /**
     * View a single trip owned by the authenticated user.
     *
     * GET /api/trips/{id}
     */
    public function show(int $id): JsonResponse
    {
        $trip = Trip::where('user_id', auth()->id())
            ->with(['tripDays.tripDestinations.destination.province'])
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => new TripResource($trip),
        ]);
    }
}
