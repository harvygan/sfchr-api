<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $table = 'events';

    protected $fillable = [
        'title',
        'description',
        'event_date',
        'event_time',
        'address',
        'latitude',
        'longitude',
    ];

    protected $casts = [
        'event_date' => 'date:Y-m-d',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    public function assignments()
    {
        return $this->hasMany(EventAssignment::class);
    }
}
