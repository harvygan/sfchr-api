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
        'geofence_radius',
        'geofence_unit',
        'geofence_shape',
        'geofence_polygon',
    ];

    protected $casts = [
        'event_date' => 'date:Y-m-d',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'geofence_radius' => 'decimal:3',
        'geofence_polygon' => 'array',
    ];

    public function assignments()
    {
        return $this->hasMany(EventAssignment::class);
    }
}
