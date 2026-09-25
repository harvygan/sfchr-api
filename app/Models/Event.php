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

    /**
     * Employee membership is stored in event_assignments. The assignment
     * model remains available because it also owns attendance fields.
     */
    public function employees()
    {
        return $this->belongsToMany(
            EmployeeModel::class,
            'event_assignments',
            'event_id',
            'employee_id',
        )->withPivot([
            'employee_code',
            'employee_name',
            'time_in',
            'time_out',
            'time_in_latitude',
            'time_in_longitude',
            'time_out_latitude',
            'time_out_longitude',
            'distance_at_time_in',
            'distance_at_time_out',
        ])->withTimestamps();
    }
}
