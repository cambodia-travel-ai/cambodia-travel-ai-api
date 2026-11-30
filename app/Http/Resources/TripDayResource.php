<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TripDayResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'day_number' => $this->day_number,
            'trip_date' => $this->trip_date,
            'title' => $this->title,
            'description' => $this->description,
            'trip_destinations' => TripDestinationResource::collection($this->whenLoaded('tripDestinations')),
        ];
    }

    /**
     * Get additional data that should be returned with the resource array.
     *
     * @return array<string, mixed>
     */
    public function with($request): array
    {
        return [
            'meta' => [
                'resource_type' => 'trip_day',
            ],
        ];
    }
}
