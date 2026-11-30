<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TripDay extends Model
{
    use HasFactory;

    protected $fillable = [
        'trip_id',
        'day_number',
        'trip_date',
        'title',
        'description',
    ];

    protected $casts = [
        'trip_id' => 'integer',
        'day_number' => 'integer',
        'trip_date' => 'date',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function tripDestinations(): HasMany
    {
        return $this->hasMany(TripDestination::class)->orderBy('visit_order', 'asc');
    }
}
