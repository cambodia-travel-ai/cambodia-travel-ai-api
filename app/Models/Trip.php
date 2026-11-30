<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    use HasFactory;

    protected $fillable = [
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
    ];

    protected $casts = [
        'user_id' => 'integer',
        'duration' => 'integer',
        'number_of_travelers' => 'integer',
        'budget' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tripDays(): HasMany
    {
        return $this->hasMany(TripDay::class)->orderBy('day_number', 'asc');
    }
}
