<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventAssignment extends Model
{
    protected $table = 'event_assignments';

    protected $fillable = [
        'event_id', 'employee_id', 'employee_code', 'employee_name',
        'time_in', 'time_out', 'time_in_latitude', 'time_in_longitude',
        'time_out_latitude', 'time_out_longitude', 'distance_at_time_in', 'distance_at_time_out',
    ];

    protected $casts = [
        'event_id' => 'integer', 'employee_id' => 'integer',
        'time_in_latitude' => 'decimal:7', 'time_in_longitude' => 'decimal:7',
        'time_out_latitude' => 'decimal:7', 'time_out_longitude' => 'decimal:7',
        'distance_at_time_in' => 'integer', 'distance_at_time_out' => 'integer',
    ];

    public function event() { return $this->belongsTo(Event::class); }
    public function employee() { return $this->belongsTo(EmployeeModel::class, 'employee_id'); }
}
