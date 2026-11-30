<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripDestination extends Model
{
    use HasFactory;

    protected $fillable = [
        'trip_day_id',
        'destination_id',
        'visit_order',
        'arrival_time',
        'departure_time',
        'estimated_cost',
        'notes',
    ];

    protected $casts = [
        'trip_day_id' => 'integer',
        'destination_id' => 'integer',
        'visit_order' => 'integer',
        'estimated_cost' => 'decimal:2',
    ];

    public function tripDay(): BelongsTo
    {
        return $this->belongsTo(TripDay::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }
}
