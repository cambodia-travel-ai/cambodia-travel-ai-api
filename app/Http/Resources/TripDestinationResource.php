<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class TripDestinationResource extends JsonResource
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
            'destination_id' => $this->destination_id,
            'visit_order' => $this->visit_order,
            'arrival_time' => $this->arrival_time instanceof \Carbon\Carbon
                ? $this->arrival_time->format('H:i')
                : $this->arrival_time,
            'departure_time' => $this->departure_time instanceof \Carbon\Carbon
                ? $this->departure_time->format('H:i')
                : $this->departure_time,
            'estimated_cost' => $this->estimated_cost,
            'notes' => $this->notes,
            'destination' => $this->whenLoaded('destination', function () {
                return [
                    'id' => $this->destination->id,
                    'name_en' => $this->destination->name_en,
                    'name_km' => $this->destination->name_km,
                    'description_en' => $this->destination->description_en,
                    'description_km' => $this->destination->description_km,
                    'address' => $this->destination->address,
                    'latitude' => $this->destination->latitude,
                    'longitude' => $this->destination->longitude,
                    'entrance_fee' => $this->destination->entrance_fee,
                    'opening_time' => $this->destination->opening_time instanceof \Carbon\Carbon
                        ? $this->destination->opening_time->format('H:i')
                        : $this->destination->opening_time,
                    'closing_time' => $this->destination->closing_time instanceof \Carbon\Carbon
                        ? $this->destination->closing_time->format('H:i')
                        : $this->destination->closing_time,
                    'image_url' => $this->destination->image_url,
                    'province' => $this->destination->province
                        ? [
                            'id' => $this->destination->province->id,
                            'name_en' => $this->destination->province->name_en,
                            'name_km' => $this->destination->province->name_km,
                        ]
                        : null,
                ];
            }),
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
                'resource_type' => 'trip_destination',
            ],
        ];
    }
}
